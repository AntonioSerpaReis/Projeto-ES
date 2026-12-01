<?php

namespace App\Listeners\Reservas;

use App\Events\Pagamentos\PaymentConfirmed;
use App\Services\Reservas\CheckoutService;

/**
 * Reservas API: consome `payment.confirmed` e confirma a reserva (publica `reservation.confirmed`).
 * Idempotente: só mexe em reservas `pending`. Na Fase 6 passa a ler o evento do RabbitMQ.
 */
class ConfirmReservationOnPayment
{
    public function __construct(private readonly CheckoutService $checkout) {}

    public function handle(PaymentConfirmed $event): void
    {
        $this->checkout->confirmAfterPayment($event->reservationId);
    }
}
