<?php

namespace App\Listeners\Reservas;

use App\Contracts\EventHandler;
use App\Services\Reservas\CheckoutService;
use App\Support\Eventos\DomainEvent;

/**
 * Reservas API: consumidor da fila `reservas.pagamentos` do RabbitMQ (`payment.confirmed`): confirma
 * a reserva (publica `reservation.confirmed`). Idempotente: só mexe em reservas `pending`; se a
 * reserva já tiver sido cancelada, pede o reembolso.
 */
class ConfirmReservationOnPayment implements EventHandler
{
    public function __construct(private readonly CheckoutService $checkout) {}

    public function consume(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');

        if ($reservationId !== null && $event->type === 'payment.confirmed') {
            $this->checkout->confirmAfterPayment($reservationId);
        }
    }
}
