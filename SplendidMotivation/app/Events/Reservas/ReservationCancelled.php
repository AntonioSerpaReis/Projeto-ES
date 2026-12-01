<?php

namespace App\Events\Reservas;

use App\Models\Reservation;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Reserva cancelada pelo cliente (`reservation.cancelled`). O motivo e o comentário não se guardam
 * na base de dados: seguem no evento para a notificação ao administrador.
 * Na Fase 6 passa a ser publicado no RabbitMQ (exchange splendid.events).
 */
class ReservationCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Reservation $reservation,
        public string $reason,
        public ?string $comment = null,
    ) {}
}
