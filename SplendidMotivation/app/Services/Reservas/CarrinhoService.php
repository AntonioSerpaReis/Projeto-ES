<?php

namespace App\Services\Reservas;

use App\Models\CartItem;
use App\Models\User;
use App\Services\Equipamentos\DisponibilidadeService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Carrinho do cliente (tabela `cart_items`, pagamentosopenapi_1.yaml: /carrinho).
 *
 * O preço e a caução vêm do domínio Equipamentos (DisponibilidadeService) e o total é sempre
 * calculado aqui, no servidor: daily_rate × dias × quantidade. Dias = fim − início (mínimo 1);
 * para o stock o último dia conta como ocupado (ver ReservedStockQueryService).
 */
class CarrinhoService
{
    public function __construct(private readonly DisponibilidadeService $disponibilidade) {}

    /**
     * Itens do carrinho, mais antigos primeiro, com `equipment_name`, `daily_rate` e `security_deposit`.
     *
     * @return Collection<int, CartItem>
     */
    public function items(User $user): Collection
    {
        $items = CartItem::query()->where('user_id', $user->id)->orderBy('id')->get();

        return $this->withPricing($items);
    }

    /** Número de linhas no carrinho (badge da navbar). */
    public function count(User $user): int
    {
        return CartItem::query()->where('user_id', $user->id)->count();
    }

    public function find(User $user, int $id): ?CartItem
    {
        $item = CartItem::query()->where('user_id', $user->id)->find($id);

        return $item === null ? null : $this->withPricing(collect([$item]))->first();
    }

    /**
     * Adiciona um equipamento. Se já houver uma linha com o mesmo equipamento e as mesmas datas,
     * soma a quantidade nessa linha.
     *
     * @param  array{equipment_id: int, quantity?: int, start_date: string, end_date: string}  $data
     *
     * @throws ValidationException stock insuficiente ou equipamento indisponível
     */
    public function add(User $user, array $data): CartItem
    {
        $quantity = (int) ($data['quantity'] ?? 1);

        $existing = CartItem::query()
            ->where('user_id', $user->id)
            ->where('equipment_id', $data['equipment_id'])
            ->whereDate('start_date', $data['start_date'])
            ->whereDate('end_date', $data['end_date'])
            ->first();

        $total = $quantity + (int) ($existing?->quantity ?? 0);

        $this->assertAvailable($user, (int) $data['equipment_id'], $total, $data['start_date'], $data['end_date'], $existing?->id);

        if ($existing !== null) {
            $existing->quantity = $total;
            $existing->save();

            return $this->withPricing(collect([$existing]))->first();
        }

        $item = CartItem::query()->create([
            'user_id' => $user->id,
            'equipment_id' => $data['equipment_id'],
            'quantity' => $quantity,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
        ]);

        return $this->withPricing(collect([$item]))->first();
    }

    /**
     * Altera a quantidade e/ou as datas (só os campos enviados) e volta a verificar o stock.
     *
     * @param  array{quantity?: int, start_date?: string, end_date?: string}  $data
     *
     * @throws ValidationException
     */
    public function update(User $user, CartItem $item, array $data): CartItem
    {
        $quantity = (int) ($data['quantity'] ?? $item->quantity);
        $start = $data['start_date'] ?? $item->start_date->toDateString();
        $end = $data['end_date'] ?? $item->end_date->toDateString();

        if ($end < $start) {
            throw ValidationException::withMessages([
                'end_date' => __('A data de fim tem de ser igual ou posterior à data de início.'),
            ]);
        }

        $this->assertAvailable($user, $item->equipment_id, $quantity, $start, $end, $item->id);

        // Instância sem os atributos de preço (só de leitura), para o save() só gravar colunas da tabela.
        $row = CartItem::query()->findOrFail($item->id);
        $row->fill(['quantity' => $quantity, 'start_date' => $start, 'end_date' => $end]);
        $row->save();

        return $this->withPricing(collect([$row]))->first();
    }

    public function remove(CartItem $item): void
    {
        $item->delete();
    }

    /** Esvazia o carrinho (depois de criada a reserva). */
    public function clear(User $user): void
    {
        CartItem::query()->where('user_id', $user->id)->delete();
    }

    /**
     * Itens sem stock suficiente para as datas escolhidas (nome do equipamento por cada um).
     *
     * @param  Collection<int, CartItem>  $items  itens com preços (items())
     * @return array<int, string> [cart_item_id => mensagem]
     */
    public function unavailableItems(Collection $items): array
    {
        $problems = [];

        foreach ($items as $item) {
            $start = $item->start_date->toDateString();
            $end = $item->end_date->toDateString();
            $available = $this->disponibilidade->availableQuantity($item->equipment_id, $start, $end);

            // Outras linhas do mesmo carrinho com o mesmo equipamento e datas sobrepostas também contam.
            $needed = $items
                ->where('equipment_id', $item->equipment_id)
                ->filter(fn (CartItem $other) => $other->start_date->toDateString() <= $end
                    && $other->end_date->toDateString() >= $start)
                ->sum('quantity');

            if ($available === null || $needed > $available) {
                $problems[$item->id] = $this->unavailableMessage(
                    (string) $item->getAttribute('equipment_name'),
                    $available,
                    $item->start_date,
                    $item->end_date,
                );
            }
        }

        return $problems;
    }

    /**
     * Resumo financeiro (schema FinancialSummary) de linhas com preço, quantidade e datas.
     *
     * @param  iterable<int, array{daily_rate: float, security_deposit: float, quantity: int, start_date: CarbonInterface|string, end_date: CarbonInterface|string}>  $lines
     * @return array{subtotal: float, delivery_fee: float, deposit_amount: float, tax_rate: float, vat_amount: float, total_amount: float}
     */
    public static function financialSummary(iterable $lines, float $deliveryFee = 0.0): array
    {
        $subtotal = 0.0;
        $deposit = 0.0;

        foreach ($lines as $line) {
            $days = self::rentalDays($line['start_date'], $line['end_date']);
            $subtotal += round($line['daily_rate'] * $days * $line['quantity'], 2);
            $deposit += round($line['security_deposit'] * $line['quantity'], 2);
        }

        return self::summaryFromParts($subtotal, $deliveryFee, $deposit);
    }

    /**
     * @return array{subtotal: float, delivery_fee: float, deposit_amount: float, tax_rate: float, vat_amount: float, total_amount: float}
     */
    public static function summaryFromParts(float $subtotal, float $deliveryFee, float $deposit): array
    {
        $taxRate = (float) config('pagamentos.checkout.tax_rate');
        $subtotal = round($subtotal, 2);
        $deliveryFee = round($deliveryFee, 2);
        $deposit = round($deposit, 2);
        $vat = round(($subtotal + $deliveryFee) * $taxRate / 100, 2);

        return [
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'deposit_amount' => $deposit,
            'tax_rate' => round($taxRate, 2),
            'vat_amount' => $vat,
            'total_amount' => round($subtotal + $deliveryFee + $vat + $deposit, 2),
        ];
    }

    /** Dias faturados: todos os dias escolhidos, incluindo o primeiro e o último (12→14 dez = 3 dias; um só dia = 1). */
    public static function rentalDays(CarbonInterface|string $start, CarbonInterface|string $end): int
    {
        $start = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->startOfDay();

        return max(1, (int) $start->diffInDays($end) + 1);
    }

    /**
     * Linhas para o financialSummary() a partir dos itens do carrinho.
     *
     * @param  Collection<int, CartItem>  $items
     * @return array<int, array{daily_rate: float, security_deposit: float, quantity: int, start_date: CarbonInterface, end_date: CarbonInterface}>
     */
    public static function linesFromCart(Collection $items): array
    {
        return $items->map(fn (CartItem $item) => [
            'daily_rate' => (float) $item->getAttribute('daily_rate'),
            'security_deposit' => (float) $item->getAttribute('security_deposit'),
            'quantity' => (int) $item->quantity,
            'start_date' => $item->start_date,
            'end_date' => $item->end_date,
        ])->values()->all();
    }

    /**
     * @throws ValidationException
     */
    private function assertAvailable(User $user, int $equipmentId, int $quantity, string $start, string $end, ?int $ignoreItemId): void
    {
        $available = $this->disponibilidade->availableQuantity($equipmentId, $start, $end);

        if ($available === null) {
            throw ValidationException::withMessages([
                'equipment_id' => __('Este equipamento não está disponível para aluguer.'),
            ]);
        }

        // O mesmo equipamento noutras linhas do carrinho, com datas sobrepostas, também ocupa stock.
        $inCart = (int) CartItem::query()
            ->where('user_id', $user->id)
            ->where('equipment_id', $equipmentId)
            ->when($ignoreItemId, fn ($q) => $q->where('id', '<>', $ignoreItemId))
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->sum('quantity');

        if ($quantity + $inCart > $available) {
            $name = $this->disponibilidade->pricing([$equipmentId])[$equipmentId]['name'] ?? '';

            throw ValidationException::withMessages([
                'quantity' => $this->unavailableMessage($name, max(0, $available - $inCart), Carbon::parse($start), Carbon::parse($end)),
            ]);
        }
    }

    private function unavailableMessage(string $name, ?int $available, CarbonInterface $start, CarbonInterface $end): string
    {
        $period = $start->format('d/m/Y').' – '.$end->format('d/m/Y');

        if ($available === null) {
            return __(':name deixou de estar disponível para aluguer.', ['name' => $name]);
        }

        if ($available <= 0) {
            return __(':name não tem unidades disponíveis entre :period.', ['name' => $name, 'period' => $period]);
        }

        return trans_choice(
            '{1} Só há :count unidade disponível de :name entre :period.|[2,*] Só há :count unidades disponíveis de :name entre :period.',
            $available,
            ['name' => $name, 'period' => $period],
        );
    }

    /**
     * @param  Collection<int, CartItem>  $items
     * @return Collection<int, CartItem>
     */
    private function withPricing(Collection $items): Collection
    {
        $pricing = $this->disponibilidade->pricing($items->pluck('equipment_id')->all());

        foreach ($items as $item) {
            $data = $pricing[$item->equipment_id] ?? null;
            $item->setAttribute('equipment_name', $data['name'] ?? null);
            $item->setAttribute('daily_rate', $data['daily_rate'] ?? 0.0);
            $item->setAttribute('security_deposit', $data['security_deposit'] ?? 0.0);
        }

        return $items;
    }
}
