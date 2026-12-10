<?php

namespace App\Services\Reservas;

use App\Events\Reservas\ReservationCancelled;
use App\Events\Reservas\ReservationConfirmed;
use App\Events\Reservas\ReservationCreated;
use App\Models\CartItem;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Services\Equipamentos\DisponibilidadeService;
use App\Services\Logistica\EntregaService;
use App\Services\Pagamentos\ReembolsoService;
use App\Services\Utilizadores\ProfileService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Checkout (pagamentosopenapi_1.yaml: GET/POST /checkout): converte o carrinho numa reserva `pending`
 * que bloqueia o stock durante 15 min enquanto o cliente paga, e confirma-a quando chega
 * `payment.confirmed`. Lê e escreve `reservations` e `reservation_items`; o resto passa pelos
 * Services dos outros domínios (carrinho, stock, entregas, perfil, reembolsos).
 *
 * Anti double-booking: a criação corre numa transação que bloqueia as linhas dos equipamentos
 * (SELECT ... FOR UPDATE) antes de contar o stock reservado (ReservedStockQueryService).
 */
class CheckoutService
{
    public function __construct(
        private readonly CarrinhoService $carrinho,
        private readonly DisponibilidadeService $disponibilidade,
        private readonly EntregaService $entregas,
        private readonly ProfileService $profiles,
        private readonly ReservaService $reservas,
        private readonly ReembolsoService $reembolsos,
    ) {}

    /**
     * Resumo antes de finalizar: itens e FinancialSummary (com a taxa de entrega se `delivery`).
     *
     * @return array{items: Collection<int, CartItem>, summary: array<string, float>}
     *
     * @throws ValidationException carrinho vazio ou sem stock
     */
    public function summary(User $user, string $deliveryMethod): array
    {
        $result = $this->summaries($user);

        return ['items' => $result['items'], 'summary' => $result['summaries'][$deliveryMethod]];
    }

    /**
     * Itens e FinancialSummary para os dois métodos de entrega, verificando o stock uma só vez
     * (ecrã de checkout, que mostra os dois totais).
     *
     * @return array{items: Collection<int, CartItem>, summaries: array{pickup: array<string, float>, delivery: array<string, float>}}
     *
     * @throws ValidationException carrinho vazio ou sem stock
     */
    public function summaries(User $user): array
    {
        $items = $this->carrinho->items($user);
        $this->assertCheckoutable($items);
        $lines = CarrinhoService::linesFromCart($items);

        return [
            'items' => $items,
            'summaries' => [
                'pickup' => CarrinhoService::financialSummary($lines, $this->deliveryFee('pickup')),
                'delivery' => CarrinhoService::financialSummary($lines, $this->deliveryFee('delivery')),
            ],
        ];
    }

    /**
     * Cria a reserva a partir do carrinho e esvazia-o.
     *
     * @param  array<string, mixed>  $data  dados validados (ProcessarCheckoutRequest)
     * @return array{reservation: Reservation, summary: array<string, float>}
     *
     * @throws ValidationException
     */
    public function create(User $user, array $data): array
    {
        $reservationId = DB::transaction(function () use ($user, $data) {
            // 1) Leituras com bloqueio primeiro (carrinho e equipamentos): a fotografia da base de dados
            //    usada para contar o stock só é tirada depois, já com os concorrentes em fila.
            $equipmentIds = CartItem::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->pluck('equipment_id')
                ->all();

            $this->disponibilidade->lockForBooking($equipmentIds);

            // 2) Stock e preços atuais.
            $items = $this->carrinho->items($user);
            $this->assertCheckoutable($items);

            $method = $data['delivery_method'];
            if ($method === 'pickup') {
                $this->assertPickupWindow(
                    (string) $data['pickup_datetime'],
                    $items->min(fn (CartItem $i) => $i->start_date->toDateString()),
                );
            }

            $summary = CarrinhoService::financialSummary(
                CarrinhoService::linesFromCart($items),
                $this->deliveryFee($method),
            );

            $delivery = $method === 'delivery' ? $data['delivery'] : null;

            $reservation = Reservation::query()->create([
                'user_id' => $user->id,
                'total_amount' => $summary['total_amount'],
                'status' => 'pending',
                'delivery_method' => $method,
                'pickup_datetime' => $method === 'pickup' ? $data['pickup_datetime'] : null,
                'delivery_address' => $delivery === null ? null : sprintf(
                    '%s, %s %s', $delivery['address'], $delivery['postal_code'], $delivery['city'],
                ),
                'expires_at' => now()->addMinutes((int) config('pagamentos.checkout.hold_minutes')),
            ]);

            foreach ($items as $item) {
                ReservationItem::query()->create([
                    'reservation_id' => $reservation->id,
                    'equipment_id' => $item->equipment_id,
                    'quantity' => $item->quantity,
                    'price_per_day' => $item->getAttribute('daily_rate'), // preço do momento
                    'start_date' => $item->start_date->toDateString(),
                    'end_date' => $item->end_date->toDateString(),
                ]);
            }

            if ($delivery !== null) {
                $this->entregas->schedule(
                    $reservation->id,
                    $delivery,
                    $summary['delivery_fee'],
                    $items->min(fn (CartItem $i) => $i->start_date->toDateString()),
                    $items->max(fn (CartItem $i) => $i->end_date->toDateString()),
                );
            }

            // NIF e telefone de faturação ficam no perfil (Utilizadores).
            $this->profiles->update($user, [
                'nif' => $data['contact_details']['nif'],
                'phone' => $data['contact_details']['phone'],
            ]);

            $this->carrinho->clear($user);

            ReservationCreated::dispatch($reservation);

            return $reservation->id;
        });

        $reservation = $this->reservas->find($reservationId);

        return ['reservation' => $reservation, 'summary' => $this->financialSummaryFor($reservation)];
    }

    /**
     * Bloqueia a reserva para a Pagamentos API cobrar (chamar dentro de uma transação) e devolve o
     * que ela precisa para decidir: estado, se o bloqueio do checkout expirou, o primeiro dia do
     * aluguer (para a caução no cartão) e o resumo financeiro.
     *
     * @return array{status: string, expired: bool, start_date: string|null, summary: array{subtotal: float, delivery_fee: float, deposit_amount: float, tax_rate: float, vat_amount: float, total_amount: float}}|null
     */
    public function lockForPayment(int $reservationId): ?array
    {
        /** @var Reservation|null $reservation */
        $reservation = Reservation::query()->with('items')->lockForUpdate()->find($reservationId);

        if ($reservation === null) {
            return null;
        }

        return [
            'status' => (string) $reservation->status,
            'expired' => $reservation->expires_at !== null && $reservation->expires_at->isPast(),
            'start_date' => $reservation->items->min(fn (ReservationItem $item) => $item->start_date->toDateString()),
            'summary' => $this->financialSummaryFor($reservation),
        ];
    }

    /**
     * Resumo financeiro de uma reserva pelo id (usado pela Pagamentos API para emitir a fatura).
     *
     * @return array{subtotal: float, delivery_fee: float, deposit_amount: float, tax_rate: float, vat_amount: float, total_amount: float}
     */
    public function financialSummaryForId(int $reservationId): array
    {
        return $this->financialSummaryFor(Reservation::query()->with('items')->findOrFail($reservationId));
    }

    /**
     * FinancialSummary de uma reserva já criada, a partir dos dados guardados: preço diário de cada
     * item (do momento da reserva), taxa de entrega e total. A caução é o que sobra do total.
     *
     * @return array{subtotal: float, delivery_fee: float, deposit_amount: float, tax_rate: float, vat_amount: float, total_amount: float}
     */
    public function financialSummaryFor(Reservation $reservation): array
    {
        $reservation->loadMissing('items');

        $subtotal = $reservation->items->sum(fn (ReservationItem $item) => round(
            (float) $item->price_per_day * CarrinhoService::rentalDays($item->start_date, $item->end_date) * $item->quantity,
            2,
        ));

        $base = CarrinhoService::summaryFromParts($subtotal, $this->entregas->feeForReservation($reservation->id), 0.0);
        $deposit = max(0.0, round((float) $reservation->total_amount - $base['total_amount'], 2));

        return CarrinhoService::summaryFromParts($base['subtotal'], $base['delivery_fee'], $deposit);
    }

    /**
     * Prolonga o bloqueio de uma reserva `pending` (ex.: referência Multibanco com prazo de dias).
     */
    public function extendHold(int $reservationId, CarbonInterface $until): void
    {
        Reservation::query()
            ->whereKey($reservationId)
            ->where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '<', $until))
            ->update(['expires_at' => $until]);
    }

    /**
     * Confirma a reserva depois de `payment.confirmed`. Idempotente: só mexe em reservas `pending`.
     *
     * Se o pagamento chegou depois de o bloqueio expirar (ex.: Multibanco pago tarde), o stock volta
     * a ser verificado; sem stock, ou se a reserva já tinha sido cancelada, a reserva fica cancelada
     * e é pedido o reembolso do que foi pago.
     */
    public function confirmAfterPayment(int $reservationId): ?Reservation
    {
        $result = DB::transaction(function () use ($reservationId) {
            /** @var Reservation|null $reservation */
            $reservation = Reservation::query()->with('items')->lockForUpdate()->find($reservationId);

            if ($reservation === null) {
                return null;
            }

            if ($reservation->status === 'cancelled') {
                $this->reembolsos->refundReservation($reservation->id);
                Log::warning('Pagamento recebido para uma reserva cancelada: reembolso pedido.', ['reservation_id' => $reservation->id]);

                return null;
            }

            if ($reservation->status !== 'pending') {
                return null; // já confirmada (webhook repetido)
            }

            if ($reservation->expires_at !== null && $reservation->expires_at->isPast()) {
                $this->disponibilidade->lockForBooking($reservation->items->pluck('equipment_id')->all());

                if (! $this->itemsStillAvailable($reservation)) {
                    $reservation->status = 'cancelled';
                    $reservation->expires_at = null;
                    $reservation->save();

                    $this->reembolsos->refundReservation($reservation->id);
                    // A fatura emitida com o pagamento é anulada (listener de reservation.cancelled).
                    ReservationCancelled::dispatch($reservation, 'payment_after_expiry');
                    Log::warning('Pagamento recebido depois de expirar o bloqueio e sem stock: reserva cancelada e reembolso pedido.', [
                        'reservation_id' => $reservation->id,
                    ]);

                    return null;
                }
            }

            $reservation->status = 'confirmed';
            $reservation->expires_at = null;
            $reservation->save();

            ReservationConfirmed::dispatch($reservation);

            return $reservation->id;
        });

        return $result === null ? null : $this->reservas->find($result);
    }

    /**
     * @param  Collection<int, CartItem>  $items
     *
     * @throws ValidationException
     */
    private function assertCheckoutable(Collection $items): void
    {
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['cart' => __('O carrinho está vazio.')]);
        }

        $problems = $this->carrinho->unavailableItems($items);

        if ($problems !== []) {
            throw ValidationException::withMessages(['items' => array_values($problems)]);
        }
    }

    /**
     * O levantamento na sede tem de ser no dia de início do aluguer ou até
     * `pagamentos.checkout.pickup_days_before` dias antes (datas na hora dos Açores).
     *
     * @throws ValidationException
     */
    private function assertPickupWindow(string $pickupDatetime, string $startDate): void
    {
        $tz = (string) config('app.display_timezone');
        $daysBefore = (int) config('pagamentos.checkout.pickup_days_before');

        $pickupDay = Carbon::parse($pickupDatetime)->setTimezone($tz)->toDateString();
        $start = Carbon::parse($startDate, $tz);
        $earliest = $start->copy()->subDays($daysBefore)->toDateString();

        if ($pickupDay < $earliest || $pickupDay > $start->toDateString()) {
            throw ValidationException::withMessages([
                'pickup_datetime' => __('O levantamento tem de ser entre :from e :to (dia de início do aluguer ou até :days dias antes).', [
                    'from' => Carbon::parse($earliest)->format('d/m/Y'),
                    'to' => $start->format('d/m/Y'),
                    'days' => $daysBefore,
                ]),
            ]);
        }
    }

    /** Depois de expirar o bloqueio, a própria reserva deixou de contar no stock reservado. */
    private function itemsStillAvailable(Reservation $reservation): bool
    {
        foreach ($reservation->items as $item) {
            $start = $item->start_date->toDateString();
            $end = $item->end_date->toDateString();

            $needed = $reservation->items
                ->where('equipment_id', $item->equipment_id)
                ->filter(fn (ReservationItem $other) => $other->start_date->toDateString() <= $end
                    && $other->end_date->toDateString() >= $start)
                ->sum('quantity');

            $available = $this->disponibilidade->availableQuantity($item->equipment_id, $start, $end);

            if ($available === null || $needed > $available) {
                return false;
            }
        }

        return true;
    }

    private function deliveryFee(string $deliveryMethod): float
    {
        return $deliveryMethod === 'delivery' ? (float) config('pagamentos.checkout.delivery_fee') : 0.0;
    }
}
