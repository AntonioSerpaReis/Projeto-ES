<?php

namespace App\Services\Logistica;

use App\Models\Delivery;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Entregas ao local (tabela `deliveries`) criadas no checkout. Lê e escreve só `deliveries`;
 * a escolha do Staff lê `users` (papel staff), como o resto da Logística.
 */
class EntregaService
{
    /** Primeira e última hora a que uma janela de entrega/recolha pode começar (hora local). */
    public const FIRST_SLOT = '08:00';

    public const LAST_SLOT = '18:00';

    /**
     * Agenda a entrega de uma reserva e, se vier a hora, a recolha no fim do aluguer (mesma morada).
     * Cada uma fica com o membro do Staff com menos paragens por fazer nesse dia (null se não houver
     * Staff: o Admin atribui depois). A taxa fica toda na entrega (a recolha tem taxa 0).
     *
     * As horas são validadas no fuso de apresentação (`app.display_timezone`): a entrega na véspera ou
     * no dia de início do aluguer, a recolha no dia de fim ou no seguinte, sempre entre FIRST_SLOT e LAST_SLOT.
     *
     * @param  array{address: string, postal_code: string, city: string, latitude: float|string, longitude: float|string, scheduled_at: string, collection_scheduled_at?: string|null, notes?: string|null}  $data
     * @param  string  $startDate  primeiro dia do aluguer (Y-m-d)
     * @param  string  $endDate  último dia do aluguer (Y-m-d)
     *
     * @throws ValidationException data fora das janelas
     */
    public function schedule(int $reservationId, array $data, float $fee, string $startDate, string $endDate): Delivery
    {
        $this->assertWindow('delivery.scheduled_at', $data['scheduled_at'], [$startDate, -1, 0],
            __('A entrega tem de ser na véspera ou no dia de início do aluguer, entre as :from e as :to.', ['from' => self::FIRST_SLOT, 'to' => self::LAST_SLOT]));

        if (! empty($data['collection_scheduled_at'])) {
            $this->assertWindow('delivery.collection_scheduled_at', $data['collection_scheduled_at'], [$endDate, 0, 1],
                __('A recolha tem de ser no último dia do aluguer ou no dia seguinte, entre as :from e as :to.', ['from' => self::FIRST_SLOT, 'to' => self::LAST_SLOT]));
        }

        $delivery = $this->createStop($reservationId, Delivery::TYPE_DELIVERY, $data, Carbon::parse($data['scheduled_at']), $fee);

        if (! empty($data['collection_scheduled_at'])) {
            $this->createStop($reservationId, Delivery::TYPE_COLLECTION, $data, Carbon::parse($data['collection_scheduled_at']), 0.0);
        }

        return $delivery;
    }

    /**
     * Tira a paragem ao colaborador quando a reserva deixa de existir (cancelada ou expirada sem
     * pagamento): sai do painel dele e deixa de contar para a distribuição. As já feitas ficam.
     *
     * @return int paragens retiradas
     */
    public function unassignForReservation(int $reservationId): int
    {
        return Delivery::query()
            ->where('reservations_id', $reservationId)
            ->where('is_delivered', false)
            ->whereNotNull('staff_id')
            ->update(['staff_id' => null]);
    }

    /**
     * @param  array{0: string, 1: int, 2: int}  $days  [dia de referência, primeiro desvio, último desvio] em dias
     *
     * @throws ValidationException
     */
    private function assertWindow(string $field, string $value, array $days, string $message): void
    {
        $tz = (string) config('app.display_timezone');
        $local = Carbon::parse($value)->setTimezone($tz);
        [$reference, $from, $to] = $days;
        $day = Carbon::parse($reference, $tz)->startOfDay();
        $time = $local->format('H:i');

        if ($local->lt($day->copy()->addDays($from)) || $local->gte($day->copy()->addDays($to + 1))
            || $time < self::FIRST_SLOT || $time > self::LAST_SLOT) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createStop(int $reservationId, string $type, array $data, Carbon $scheduledAt, float $fee): Delivery
    {
        return Delivery::query()->create([
            'reservations_id' => $reservationId,
            'staff_id' => $this->leastBusyStaffId($scheduledAt),
            'type' => $type,
            'is_delivered' => false,
            'address' => $data['address'],
            'postal_code' => $data['postal_code'],
            'city' => $data['city'],
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'scheduled_at' => $scheduledAt,
            'delivery_fee' => round($fee, 2),
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /** Taxa de entrega cobrada numa reserva (0 se for levantamento no armazém). */
    public function feeForReservation(int $reservationId): float
    {
        return round((float) Delivery::query()->where('reservations_id', $reservationId)->sum('delivery_fee'), 2);
    }

    private function leastBusyStaffId(Carbon $day): ?int
    {
        $staff = User::query()
            ->where('role', 'staff')
            ->withCount(['deliveriesAsStaff as deliveries_that_day' => fn ($q) => $q
                ->where('is_delivered', false)
                ->whereDate('scheduled_at', $day->toDateString())])
            ->orderBy('deliveries_that_day')
            ->orderBy('id')
            ->first();

        return $staff?->id;
    }
}
