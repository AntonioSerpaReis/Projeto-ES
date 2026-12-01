<?php

namespace App\Services\Logistica;

use App\Models\Delivery;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Entregas ao local (tabela `deliveries`) criadas no checkout. Lê e escreve só `deliveries`;
 * a escolha do Staff lê `users` (papel staff), como o resto da Logística.
 */
class EntregaService
{
    /**
     * Agenda a entrega de uma reserva e atribui automaticamente o membro do Staff com menos
     * entregas por fazer nesse dia (null se não houver Staff: o Admin atribui depois).
     *
     * @param  array{address: string, postal_code: string, city: string, latitude: float|string, longitude: float|string, scheduled_at: string, notes?: string|null}  $data
     */
    public function schedule(int $reservationId, array $data, float $fee): Delivery
    {
        $scheduledAt = Carbon::parse($data['scheduled_at']);

        return Delivery::query()->create([
            'reservations_id' => $reservationId,
            'staff_id' => $this->leastBusyStaffId($scheduledAt),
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
