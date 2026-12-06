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
     * Todas as paragens de uma reserva (feitas e por fazer), para a página da reserva no painel do Staff.
     * A morada vem sempre: quem a mostra decide (RGPD: só ao colaborador atribuído).
     *
     * @return array<int, array{id: int, type: string, staff_id: int|null, scheduled_at: Carbon|null, done: bool, completed_at: Carbon|null, address: string|null, postal_code: string|null, city: string|null}>
     */
    public function stopsForReservation(int $reservationId): array
    {
        return Delivery::query()
            ->where('reservations_id', $reservationId)
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Delivery $d) => [
                'id' => $d->id,
                'type' => (string) $d->type,
                'staff_id' => $d->staff_id === null ? null : (int) $d->staff_id,
                'scheduled_at' => $d->scheduled_at,
                'done' => (bool) $d->is_delivered,
                'completed_at' => $d->completed_at,
                'address' => $d->address,
                'postal_code' => $d->postal_code,
                'city' => $d->city,
            ])
            ->all();
    }

    /**
     * Paragens atribuídas a um colaborador nestas reservas: [reserva => [tipo => id da paragem]].
     *
     * @param  array<int, int>  $reservationIds
     * @return array<int, array<string, int>>
     */
    public function assignedStopIds(int $staffId, array $reservationIds): array
    {
        if ($reservationIds === []) {
            return [];
        }

        $map = [];
        Delivery::query()
            ->where('staff_id', $staffId)
            ->whereIn('reservations_id', array_values(array_unique($reservationIds)))
            ->orderBy('id')
            ->get(['id', 'reservations_id', 'type'])
            ->each(function (Delivery $d) use (&$map) {
                $map[(int) $d->reservations_id][(string) $d->type] ??= $d->id;
            });

        return $map;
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
