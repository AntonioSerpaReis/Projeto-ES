<?php

namespace App\Services\Reservas;

use App\Events\Reservas\ReservationCancelled;
use App\Events\Reservas\ReservationCompleted;
use App\Events\Reservas\ReservationExpired;
use App\Events\Reservas\ReservationPickedUp;
use App\Exceptions\Reservas\ReservationNotCancellableException;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Equipamentos\EquipmentLookupService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reservas do cliente (reservasopenapi_1.yaml): listagem com métricas, detalhe, cancelamento e
 * levantamento. Lê e escreve só `reservations`, `reservation_items` e `rentals`; os nomes dos
 * equipamentos vêm do domínio Equipamentos.
 */
class ReservaService
{
    /** Estados em que o cliente ainda pode cancelar. */
    public const CANCELLABLE_STATUSES = ['pending', 'confirmed'];

    public function __construct(private readonly EquipmentLookupService $equipment) {}

    /**
     * Reservas do utilizador, mais recentes primeiro.
     *
     * @param  array{status?: string, search?: string|null, from?: string, to?: string}  $filters
     * @return Collection<int, Reservation>
     */
    public function listForUser(User $user, array $filters): Collection
    {
        $query = Reservation::query()
            ->where('user_id', $user->id)
            ->with('items')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['search']) && trim($filters['search']) !== '') {
            $this->applySearch($query, trim($filters['search']));
        }

        // Período: reservas com algum item que se sobreponha a [from, to] (intervalo inclusivo).
        if (! empty($filters['from']) || ! empty($filters['to'])) {
            $query->whereHas('items', function (Builder $q) use ($filters) {
                if (! empty($filters['from'])) {
                    $q->where('end_date', '>=', $filters['from']);
                }
                if (! empty($filters['to'])) {
                    $q->where('start_date', '<=', $filters['to']);
                }
            });
        }

        return $this->withEquipmentNames($query->get());
    }

    /**
     * Métricas do topo do histórico, sobre todas as reservas do utilizador (sem filtros).
     *
     * @return array{total_reservations: int, active_or_scheduled: int, total_invested: float}
     */
    public function metricsForUser(User $user): array
    {
        $base = Reservation::query()->where('user_id', $user->id);

        return [
            'total_reservations' => (clone $base)->count(),
            // confirmadas (por levantar/entregar) e em curso (equipamento com o cliente)
            'active_or_scheduled' => (clone $base)->whereIn('status', ['confirmed', 'in_progress'])->count(),
            'total_invested' => round((float) (clone $base)
                ->where(fn (Builder $q) => $q->whereNull('status')->orWhere('status', '<>', 'cancelled'))
                ->sum('total_amount'), 2),
        ];
    }

    public function find(int $id): ?Reservation
    {
        $reservation = Reservation::query()->with('items')->find($id);

        return $reservation === null ? null : $this->withEquipmentNames(collect([$reservation]))->first();
    }

    public function exists(int $id): bool
    {
        return Reservation::query()->whereKey($id)->exists();
    }

    /**
     * O equipamento ficou com o cliente (levantamento no armazém ou entrega no local): `confirmed` → `in_progress`.
     * Idempotente: noutros estados não muda nada.
     */
    public function markInProgress(int $id): bool
    {
        return Reservation::query()->whereKey($id)->where('status', 'confirmed')->update(['status' => 'in_progress']) > 0;
    }

    /**
     * Levantamento no armazém registado pelo Staff: `confirmed` → `in_progress` e publica `reservation.picked_up`.
     *
     * @return bool false se a reserva já não estava `confirmed` (levantada entretanto, cancelada, ...)
     */
    public function markPickedUp(int $id, ?int $staffId = null): bool
    {
        if (! $this->markInProgress($id)) {
            return false;
        }

        ReservationPickedUp::dispatch(Reservation::query()->findOrFail($id), $staffId);

        return true;
    }

    /**
     * Devolução registada pelo Staff: `in_progress` → `completed`. Publica `reservation.completed` com o
     * acerto decidido na devolução (a Pagamentos API trata da caução ao consumir o evento).
     *
     * @param  array{devolution_id: int, late_fee: float, damage_fee: float, deposit_retained_amount: float, amount_due: float, staff_id?: int}  $settlement
     * @return bool false se a reserva não estava `in_progress`
     */
    public function markCompleted(int $id, array $settlement): bool
    {
        $updated = Reservation::query()->whereKey($id)->where('status', 'in_progress')->update(['status' => 'completed']) > 0;

        if ($updated) {
            ReservationCompleted::dispatch(Reservation::query()->findOrFail($id), $settlement);
        }

        return $updated;
    }

    /**
     * Reservas com levantamento no armazém marcado para o dia (pela hora de levantamento ou, sem ela, pelo
     * primeiro dia do aluguer), pagas ou já levantadas. Com os itens (e o nome dos equipamentos) e o cliente.
     *
     * @return Collection<int, Reservation>
     */
    public function pickupsOn(Carbon $day): Collection
    {
        $from = $day->copy()->startOfDay();
        $to = $day->copy()->endOfDay();

        $reservations = Reservation::query()
            ->with(['items', 'user:id,name,phone'])
            ->where('delivery_method', 'pickup')
            ->whereIn('status', ['confirmed', 'in_progress', 'completed'])
            ->where(function (Builder $q) use ($from, $to) {
                $q->whereBetween('pickup_datetime', [$from->copy()->utc(), $to->copy()->utc()])
                    ->orWhere(fn (Builder $q) => $q->whereNull('pickup_datetime')
                        ->whereHas('items', fn (Builder $i) => $i->whereDate('start_date', $from->toDateString())));
            })
            ->get()
            ->sortBy(fn (Reservation $r) => $r->pickup_datetime?->getTimestamp() ?? 0)
            ->values();

        return $this->withEquipmentNames($reservations);
    }

    /**
     * Reservas com o equipamento com o cliente (`in_progress`), com os itens e o cliente.
     *
     * @return Collection<int, Reservation>
     */
    public function inProgress(): Collection
    {
        return $this->withEquipmentNames(Reservation::query()
            ->with(['items', 'user:id,name,phone'])
            ->where('status', 'in_progress')
            ->orderBy('id')
            ->get());
    }

    /** Reserva com os itens (e o nome dos equipamentos) e o cliente, ou null. */
    public function findWithClient(int $id): ?Reservation
    {
        $reservation = Reservation::query()->with(['items', 'user:id,name,phone'])->find($id);

        return $reservation === null ? null : $this->withEquipmentNames(collect([$reservation]))->first();
    }

    /** Dia previsto do levantamento (fuso de apresentação): a hora marcada ou o primeiro dia do aluguer. */
    public static function pickupDay(Reservation $reservation): ?Carbon
    {
        if ($reservation->pickup_datetime !== null) {
            return $reservation->pickup_datetime->copy()->setTimezone(config('app.display_timezone'))->startOfDay();
        }

        $first = $reservation->items->map(fn ($i) => $i->start_date?->toDateString())->filter()->min();

        return $first === null ? null : Carbon::parse($first, config('app.display_timezone'))->startOfDay();
    }

    /** Último dia do aluguer (o intervalo é inclusivo). */
    public static function endDay(Reservation $reservation): ?Carbon
    {
        $last = $reservation->items->map(fn ($i) => $i->end_date?->toDateString())->filter()->max();

        return $last === null ? null : Carbon::parse($last, config('app.display_timezone'))->startOfDay();
    }

    /**
     * Estado de cada reserva (para a Pagamentos API decidir sobre faturas e cauções).
     *
     * @param  array<int, int>  $ids
     * @return array<int, string> [id => status]
     */
    public function statusesByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Reservation::query()
            ->whereIn('id', array_values(array_unique($ids)))
            ->pluck('status', 'id')
            ->map(fn ($status) => (string) $status)
            ->all();
    }

    /**
     * Cancela a reserva (`status = cancelled`). O stock fica livre de imediato: as reservas canceladas
     * deixam de contar no ReservedStockQueryService. Publica `reservation.cancelled` depois do commit.
     *
     * Deve ser chamado dentro de uma transação (bloqueia a linha da reserva).
     *
     * @throws ReservationNotCancellableException
     */
    public function cancel(Reservation $reservation, string $reason, ?string $comment = null): Reservation
    {
        /** @var Reservation $locked */
        $locked = Reservation::query()->with(['items', 'rental'])->lockForUpdate()->findOrFail($reservation->id);

        $this->assertCancellable($locked);

        $locked->status = 'cancelled';
        $locked->expires_at = null;
        $locked->save();

        ReservationCancelled::dispatch($locked, $reason, $comment);

        return $locked;
    }

    /**
     * Cancela as reservas `pending` cujo bloqueio do checkout expirou há mais de
     * `reservas.expiry_grace_minutes` (margem para um MB WAY ou 3-D Secure ainda em curso).
     * O stock já estava livre desde `expires_at`; aqui só se acerta o estado e se publica
     * `reservation.expired`. Um pagamento que chegue depois é reembolsado (CheckoutService::confirmAfterPayment).
     *
     * @return int número de reservas canceladas
     */
    public function expirePending(): int
    {
        $cutoff = now()->subMinutes((int) config('reservas.expiry_grace_minutes'));
        $expired = 0;

        Reservation::query()
            ->where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $cutoff)
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use ($cutoff, &$expired) {
                DB::transaction(function () use ($id, $cutoff, &$expired) {
                    /** @var Reservation|null $locked */
                    $locked = Reservation::query()->lockForUpdate()->find($id);

                    // Pode ter sido paga ou prolongada (Multibanco) entretanto.
                    if ($locked === null || $locked->status !== 'pending'
                        || $locked->expires_at === null || $locked->expires_at->gte($cutoff)) {
                        return;
                    }

                    $locked->status = 'cancelled';
                    $locked->expires_at = null;
                    $locked->save();

                    ReservationExpired::dispatch($locked);
                    $expired++;
                });
            });

        return $expired;
    }

    /**
     * Detalhes de levantamento (só reservas com `delivery_method = pickup`).
     *
     * @return array{reservation_id: int, pickup_location: string, pickup_datetime: string|null, status: string, picked_up_at: string|null, qr_code_reference: string}
     */
    public function pickupDetails(Reservation $reservation): array
    {
        $pickedUpAt = $reservation->rental?->picked_up_at;

        return [
            'reservation_id' => $reservation->id,
            'pickup_location' => (string) config('reservas.pickup_location'),
            'pickup_datetime' => $reservation->pickup_datetime?->toIso8601String(),
            'status' => $pickedUpAt !== null ? 'picked_up' : 'pending_pickup',
            'picked_up_at' => $pickedUpAt?->toIso8601String(),
            'qr_code_reference' => 'PICKUP-QR-'.self::number($reservation->id),
        ];
    }

    /** Número da encomenda com 4 dígitos (418 → "0418"). */
    public static function number(int $id): string
    {
        return str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }

    /** Referência mostrada ao cliente (418 → "#0418"). */
    public static function reference(int $id): string
    {
        return '#'.self::number($id);
    }

    /**
     * @throws ReservationNotCancellableException
     */
    private function assertCancellable(Reservation $reservation): void
    {
        if ($reservation->status === 'cancelled') {
            throw new ReservationNotCancellableException(__('A reserva já está cancelada.'));
        }

        if ($reservation->status === 'completed') {
            throw new ReservationNotCancellableException(__('A reserva já está concluída e não pode ser cancelada.'));
        }

        if ($reservation->rental !== null) {
            throw new ReservationNotCancellableException(__('O equipamento já foi levantado: a reserva não pode ser cancelada.'));
        }

        if (! in_array($reservation->status, self::CANCELLABLE_STATUSES, true)) {
            throw new ReservationNotCancellableException(__('A reserva não pode ser cancelada no estado atual.'));
        }

        $startsAt = $this->startsAt($reservation);
        $hours = (int) config('reservas.cancellation_min_hours', 48);

        if ($startsAt !== null && now()->addHours($hours)->greaterThan($startsAt)) {
            throw new ReservationNotCancellableException(
                __('Só é possível cancelar até :hours horas antes do início da reserva.', ['hours' => $hours])
            );
        }
    }

    /** Início da reserva: o primeiro dia dos itens (00:00) ou a hora de levantamento, o que vier antes. */
    private function startsAt(Reservation $reservation): ?Carbon
    {
        $candidates = $reservation->items
            ->map(fn ($item) => $item->start_date?->copy()->startOfDay())
            ->filter();

        if ($reservation->pickup_datetime !== null) {
            $candidates->push($reservation->pickup_datetime);
        }

        return $candidates->sort()->first();
    }

    /** Pesquisa pelo número da encomenda (418, 0418, #0418) ou pelo nome de um equipamento. */
    private function applySearch(Builder $query, string $term): void
    {
        $equipmentIds = $this->equipment->idsMatchingName($term);
        $number = ltrim($term, '#');
        $isNumber = $number !== '' && ctype_digit($number);

        if (! $isNumber && $equipmentIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $q) use ($isNumber, $number, $equipmentIds) {
            if ($isNumber) {
                $q->orWhere('id', (int) $number);
            }
            if ($equipmentIds !== []) {
                $q->orWhereHas('items', fn (Builder $items) => $items->whereIn('equipment_id', $equipmentIds));
            }
        });
    }

    /**
     * Junta o nome de cada equipamento aos itens (atributo `equipment_name`, só de leitura).
     *
     * @param  Collection<int, Reservation>  $reservations
     * @return Collection<int, Reservation>
     */
    private function withEquipmentNames(Collection $reservations): Collection
    {
        $ids = $reservations->flatMap(fn (Reservation $r) => $r->items->pluck('equipment_id'))->all();
        $names = $this->equipment->namesByIds($ids);

        foreach ($reservations as $reservation) {
            foreach ($reservation->items as $item) {
                $item->setAttribute('equipment_name', $names[$item->equipment_id] ?? null);
            }
        }

        return $reservations;
    }
}
