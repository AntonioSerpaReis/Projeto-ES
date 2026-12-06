<?php

namespace App\Services\Logistica;

use App\Models\Delivery;
use App\Models\Devolution;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Consultas do domínio Logística usadas por outros domínios (que não leem estas tabelas diretamente).
 */
class StaffActivityQueryService
{
    /** O staff registou levantamentos, devoluções ou entregas? (histórico operacional) */
    public function hasRecords(User $user): bool
    {
        return Rental::query()->where('staff_id', $user->id)->exists()
            || Devolution::query()->where('staff_id', $user->id)->exists()
            || Delivery::query()->where('staff_id', $user->id)->exists();
    }

    /**
     * Hora prevista de cada paragem por fazer de uma reserva (entrega e/ou recolha), para os avisos
     * à equipa. Sem moradas (RGPD: só o colaborador atribuído as vê).
     *
     * @return array<int, array{type: string, scheduled_at: Carbon|null}>
     */
    public function pendingStopTimes(int $reservationId): array
    {
        return Delivery::query()
            ->where('reservations_id', $reservationId)
            ->where('is_delivered', false)
            ->orderBy('scheduled_at')
            ->get(['type', 'scheduled_at'])
            ->map(fn (Delivery $d) => ['type' => (string) $d->type, 'scheduled_at' => $d->scheduled_at])
            ->all();
    }

    /**
     * Paragens por fazer de uma reserva que já têm colaborador atribuído (para o avisar).
     *
     * @return array<int, array{id: int, staff_id: int, type: string, scheduled_at: Carbon|null, city: string|null}>
     */
    public function assignedStopsForReservation(int $reservationId): array
    {
        return Delivery::query()
            ->where('reservations_id', $reservationId)
            ->where('is_delivered', false)
            ->whereNotNull('staff_id')
            ->orderBy('scheduled_at')
            ->get(['id', 'staff_id', 'type', 'scheduled_at', 'city'])
            ->map(fn (Delivery $d) => [
                'id' => $d->id,
                'staff_id' => (int) $d->staff_id,
                'type' => (string) $d->type,
                'scheduled_at' => $d->scheduled_at,
                'city' => $d->city,
            ])
            ->all();
    }
}
