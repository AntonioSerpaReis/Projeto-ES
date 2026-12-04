<?php

namespace App\Events\Reservas;

use App\Models\Reservation;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Reserva `pending` cancelada porque o bloqueio do checkout expirou sem pagamento (`reservation.expired`).
 * Na Fase 6 passa a ser publicado no RabbitMQ (exchange splendid.events).
 */
class ReservationExpired implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Reservation $reservation) {}
}
