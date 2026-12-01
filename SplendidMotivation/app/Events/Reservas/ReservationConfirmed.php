<?php

namespace App\Events\Reservas;

use App\Models\Reservation;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Reserva paga e confirmada (`reservation.confirmed`), em resposta a `payment.confirmed`.
 * Na Fase 6 passa a ser publicado no RabbitMQ (exchange splendid.events).
 */
class ReservationConfirmed implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Reservation $reservation) {}
}
