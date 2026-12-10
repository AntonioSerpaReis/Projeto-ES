<?php

namespace App\Services\Logistica;

use App\Events\Logistica\EquipmentDamaged;
use App\Models\Delivery;
use App\Models\Devolution;
use App\Models\DevolutionItem;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Equipamentos\ManutencaoService;
use App\Services\Pagamentos\PagamentoQueryService;
use App\Services\Reservas\ReservaService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Devolução do equipamento (logisticaopenapi_2.yaml: POST /reservas/{id}/devolucao, ecrã 27).
 *
 * Regista `devolutions` e uma linha de `devolution_items` por equipamento (ou por parte avariada), com as
 * fotografias da avaria na medialibrary. Os itens enviados para manutenção abrem uma manutenção corretiva
 * (Equipamentos) e cada avaria publica `equipment.damaged`. A reserva passa a `completed` (Reservas), que
 * publica `reservation.completed` com os valores: a Pagamentos API cria a proposta de acerto (o cliente
 * pode contestar antes de a caução ser capturada).
 *
 * Valores (sempre calculados aqui, nunca confiados ao browser):
 * - taxa de atraso sugerida = dias de atraso × soma do preço diário × quantidade. O Staff pode baixá-la
 *   ou prescindir dela; acima disso o acerto passa pelo Admin antes de chegar ao cliente;
 * - a cobrar = taxa de atraso + danos;
 * - retido da caução = min(a cobrar, caução); o excedente fica em dívida (nunca se cobra o cartão guardado).
 */
class DevolucaoService
{
    /** Estados da caução em que ainda há dinheiro garantido (cativado, pago ou a cativar). */
    private const DEPOSIT_STATES = ['held', 'charged', 'scheduled'];

    public function __construct(
        private readonly ReservaService $reservas,
        private readonly PagamentoQueryService $pagamentos,
        private readonly ManutencaoService $manutencoes,
    ) {}

    /**
     * Dados do ecrã Registar devolução (a partir do aluguer).
     *
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException aluguer inexistente ou já devolvido
     */
    public function details(int $rentalId): array
    {
        $rental = Rental::query()->with('devolution')->find($rentalId);
        $reservation = $rental === null ? null : $this->reservas->findWithClient((int) $rental->reservation_id);

        if ($rental === null || $reservation === null || $rental->devolution !== null || $reservation->status !== 'in_progress') {
            throw (new ModelNotFoundException)->setModel(Rental::class, [$rentalId]);
        }

        $collection = $this->collection($reservation->id);
        $returnedAt = $this->defaultReturnedAt($collection);
        $due = $this->dueDay($reservation, $collection);

        return [
            'rental' => $rental,
            'reservation' => $reservation,
            'collection' => $collection,
            'due_day' => $due,
            'returned_at' => $returnedAt,
            'late_days' => $this->lateDays($due, $returnedAt),
            'late_fee_per_day' => $this->dailyTotal($reservation),
            'deposit' => $this->depositAmount($reservation->id),
            'payment_method' => $this->pagamentos->paymentMethod($reservation->id),
            'payment_method_label' => $this->pagamentos->paymentMethodLabel($reservation->id),
        ];
    }

    /**
     * @param  array{returned_at?: string|null, items: array<int, array<string, mixed>>, late_fee?: float|null, damage_fee?: float|null}  $data
     *
     * @throws ModelNotFoundException reserva ou aluguer inexistente (404)
     * @throws ValidationException devolução já registada, equipamento por levantar ou itens que não batem certo (422)
     */
    public function register(User $staff, int $reservationId, array $data): Devolution
    {
        $reservation = $this->reservas->findWithClient($reservationId);
        $rental = $reservation === null ? null : Rental::query()->with('devolution')->where('reservation_id', $reservationId)->first();

        if ($reservation === null || $rental === null) {
            throw (new ModelNotFoundException)->setModel(Rental::class, [$reservationId]);
        }

        if ($rental->devolution !== null || $reservation->status === 'completed') {
            throw ValidationException::withMessages(['reservation' => __('A devolução desta reserva já foi registada.')]);
        }

        if ($reservation->status !== 'in_progress') {
            throw ValidationException::withMessages(['reservation' => __('O equipamento desta reserva não está com o cliente.')]);
        }

        $this->assertAllItemsReturned($reservation, $data['items']);

        $collection = $this->collection($reservation->id);
        $returnedAt = isset($data['returned_at']) ? Carbon::parse($data['returned_at']) : $this->defaultReturnedAt($collection);

        if ($rental->picked_up_at !== null && $returnedAt->lt($rental->picked_up_at)) {
            throw ValidationException::withMessages(['returned_at' => __('A devolução não pode ser anterior ao levantamento.')]);
        }

        $lateFee = round(max(0.0, (float) ($data['late_fee'] ?? 0)), 2);
        $damageFee = round(max(0.0, (float) ($data['damage_fee'] ?? 0)), 2);
        $suggestedLateFee = $this->suggestedLateFee($reservation, $returnedAt);
        $deposit = $this->depositAmount($reservation->id);
        $amountDue = round($lateFee + $damageFee, 2);
        $retained = round(min($amountDue, $deposit), 2);

        return DB::transaction(function () use ($staff, $reservation, $rental, $data, $returnedAt, $lateFee, $damageFee, $suggestedLateFee, $deposit, $amountDue, $retained) {
            $devolution = Devolution::query()->create([
                'staff_id' => $staff->id,
                'rental_id' => $rental->id,
                'returned_at' => $returnedAt,
                'late_fee' => $lateFee,
                'damage_fee' => $damageFee > 0 ? $damageFee : null,
                'deposit_returned' => $deposit > 0 && $retained < $deposit,
                'deposit_retained_amount' => $retained > 0 ? $retained : null,
            ]);

            foreach ($data['items'] as $line) {
                $this->registerItem($staff, $reservation, $devolution, $line);
            }

            $rental->update(['status' => 'returned']);

            if (! $this->reservas->markCompleted($reservation->id, [
                'devolution_id' => $devolution->id,
                'late_fee' => $lateFee,
                'late_fee_suggested' => $suggestedLateFee,
                'damage_fee' => $damageFee,
                'deposit_retained_amount' => $retained,
                'amount_due' => $amountDue,
                'staff_id' => $staff->id,
            ])) {
                throw ValidationException::withMessages(['reservation' => __('A devolução desta reserva já foi registada.')]);
            }

            return $devolution->load('items');
        });
    }

    /**
     * Avarias registadas nas devoluções (ids de `devolution_items`), para a Equipamentos API contar as
     * que ainda não têm manutenção concluída.
     *
     * @return array<int, int>
     */
    public function damagedItemIds(): array
    {
        return DevolutionItem::query()->where('condition_status', 'damaged')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Taxa de atraso sugerida: dias de atraso × soma do preço diário × quantidade dos itens. */
    /**
     * Taxa de atraso calculada para uma devolução já registada, para o Admin a comparar com a do Staff.
     * Null se a reserva ainda não foi devolvida.
     */
    public function suggestedLateFeeFor(int $reservationId): ?float
    {
        $devolution = Rental::query()->with('devolution')->where('reservation_id', $reservationId)->first()?->devolution;
        $reservation = $devolution?->returned_at === null ? null : $this->reservas->find($reservationId);

        return $reservation === null ? null : $this->suggestedLateFee($reservation, $devolution->returned_at);
    }

    public function suggestedLateFee(Reservation $reservation, Carbon $returnedAt): float
    {
        $due = $this->dueDay($reservation, $this->collection($reservation->id));

        return round($this->lateDays($due, $returnedAt) * $this->dailyTotal($reservation), 2);
    }

    /** @param  array<string, mixed>  $line */
    private function registerItem(User $staff, Reservation $reservation, Devolution $devolution, array $line): void
    {
        $damaged = ($line['condition_status'] ?? 'good') === 'damaged';

        /** @var DevolutionItem $item */
        $item = $devolution->items()->create([
            'equipment_id' => (int) $line['equipment_id'],
            'condition_status' => $damaged ? 'damaged' : 'good',
            'quantity' => (int) $line['quantity'],
            'damage_type' => $damaged ? ($line['damage_type'] ?? null) : null,
            'damage_notes' => $damaged && isset($line['damage_notes']) ? Str::limit(trim((string) $line['damage_notes']), 250, '') : null,
            'severity' => $damaged ? ($line['severity'] ?? null) : null,
            'damage_photo_url' => $damaged ? ($line['damage_photo_url'] ?? null) : null,
        ]);

        if (! $damaged) {
            return;
        }

        $photos = array_filter($line['damage_photos'] ?? [], fn ($f) => $f instanceof UploadedFile);
        foreach ($photos as $photo) {
            $item->addMedia($photo)
                ->usingFileName(Str::uuid().'.'.$photo->extension())
                ->toMediaCollection(DevolutionItem::PHOTOS_COLLECTION);
        }

        if ($photos !== []) {
            $item->update(['damage_photo_url' => $item->getFirstMediaUrl(DevolutionItem::PHOTOS_COLLECTION)]);
        }

        $maintenanceId = null;
        if (! empty($line['send_to_maintenance'])) {
            $description = implode(' — ', array_filter([
                __('Avaria na devolução :ref', ['ref' => ReservaService::reference($reservation->id)]),
                $item->damage_type,
                $item->damage_notes,
            ]));
            $maintenanceId = $this->manutencoes->openCorrective($staff->id, $item->equipment_id, $item->quantity, $description, $item->id)->id;
        }

        EquipmentDamaged::dispatch($reservation->id, $item->id, (int) $item->equipment_id, (int) $item->quantity, $item->severity, $maintenanceId);
    }

    /**
     * Todas as unidades reservadas têm de voltar (as perdidas registam-se como avaria "Peça em falta").
     *
     * @param  array<int, array<string, mixed>>  $lines
     *
     * @throws ValidationException
     */
    private function assertAllItemsReturned(Reservation $reservation, array $lines): void
    {
        $reserved = $reservation->items->groupBy('equipment_id')->map(fn ($items) => (int) $items->sum('quantity'));
        $returned = collect($lines)->groupBy(fn ($l) => (int) $l['equipment_id'])->map(fn ($ls) => (int) $ls->sum('quantity'));

        if ($returned->keys()->diff($reserved->keys())->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => __('Há equipamentos que não pertencem a esta reserva.')]);
        }

        foreach ($reserved as $equipmentId => $quantity) {
            if (($returned[$equipmentId] ?? 0) !== $quantity) {
                throw ValidationException::withMessages(['items' => __('Indica o estado de todas as unidades reservadas (as que faltam registam-se como avaria).')]);
            }
        }
    }

    /** Recolha no local marcada para a reserva (a devolução fica "por conferir" depois de recolhida). */
    public function collection(int $reservationId): ?Delivery
    {
        return Delivery::query()
            ->where('reservations_id', $reservationId)
            ->where('type', Delivery::TYPE_COLLECTION)
            ->latest('id')
            ->first();
    }

    /** Dia em que o equipamento tem de voltar: o da recolha marcada ou o último dia do aluguer. */
    public function dueDay(Reservation $reservation, ?Delivery $collection): ?Carbon
    {
        if ($collection !== null && $collection->scheduled_at !== null) {
            return $collection->scheduled_at->copy()->setTimezone(config('app.display_timezone'))->startOfDay();
        }

        return ReservaService::endDay($reservation);
    }

    private function defaultReturnedAt(?Delivery $collection): Carbon
    {
        return $collection?->is_delivered && $collection->completed_at !== null ? $collection->completed_at->copy() : now();
    }

    private function lateDays(?Carbon $due, Carbon $returnedAt): int
    {
        if ($due === null) {
            return 0;
        }

        $returnedDay = $returnedAt->copy()->setTimezone(config('app.display_timezone'))->startOfDay();

        return max(0, (int) $due->diffInDays($returnedDay, false));
    }

    private function dailyTotal(Reservation $reservation): float
    {
        return round((float) $reservation->items->sum(fn ($i) => (float) $i->price_per_day * (int) $i->quantity), 2);
    }

    private function depositAmount(int $reservationId): float
    {
        $deposit = $this->pagamentos->depositState($reservationId);

        return in_array($deposit['state'], self::DEPOSIT_STATES, true) ? (float) $deposit['amount'] : 0.0;
    }
}
