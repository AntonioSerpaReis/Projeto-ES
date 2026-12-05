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
     * Agenda a entrega de uma reserva e, se vier a hora, a recolha no fim do aluguer (mesma morada).
     * Cada uma fica com o membro do Staff com menos paragens por fazer nesse dia (null se não houver
     * Staff: o Admin atribui depois). A taxa fica toda na entrega (a recolha tem taxa 0).
     *
     * @param  array{address: string, postal_code: string, city: string, latitude: float|string, longitude: float|string, scheduled_at: string, collection_scheduled_at?: string|null, notes?: string|null}  $data
     */
    public function schedule(int $reservationId, array $data, float $fee): Delivery
    {
        $delivery = $this->createStop($reservationId, Delivery::TYPE_DELIVERY, $data, Carbon::parse($data['scheduled_at']), $fee);

        if (! empty($data['collection_scheduled_at'])) {
            $this->createStop($reservationId, Delivery::TYPE_COLLECTION, $data, Carbon::parse($data['collection_scheduled_at']), 0.0);
        }

        return $delivery;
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
