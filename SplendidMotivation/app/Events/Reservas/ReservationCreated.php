<?php

namespace App\Events\Reservas;

use App\Models\Reservation;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Reserva criada a partir do carrinho no POST /checkout (`reservation.created`), ainda `pending`
 * à espera do pagamento. Na Fase 6 passa a ser publicado no RabbitMQ (exchange splendid.events).
 */
class ReservationCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Reservation $reservation) {}
}
