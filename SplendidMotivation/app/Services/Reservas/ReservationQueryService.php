<?php

namespace App\Services\Reservas;

use App\Models\Reservation;
use App\Models\User;

/**
 * Consultas do domínio Reservas usadas por outros domínios (que não leem a tabela diretamente).
 */
class ReservationQueryService
{
    /** Estados em que a reserva ainda está a decorrer (ver CLAUDE.md: estados da reserva). */
    public const ACTIVE_STATUSES = ['pending', 'confirmed', 'in_progress'];

    public function hasActiveReservations(User $user): bool
    {
        return Reservation::query()
            ->where('user_id', $user->id)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->exists();
    }

    /** Tem alguma reserva (em qualquer estado)? É histórico financeiro e não se apaga. */
    public function hasAnyReservation(User $user): bool
    {
        return Reservation::query()->where('user_id', $user->id)->exists();
    }
}
