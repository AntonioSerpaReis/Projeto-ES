<?php

namespace App\Listeners\Pagamentos;

use App\Events\Reservas\ReservationCancelled;
use App\Services\Pagamentos\FaturaService;

/**
 * Pagamentos API: consome `reservation.cancelled` e anula a fatura em vigor (o valor pago é
 * reembolsado). Idempotente. Na Fase 6 passa a ler o evento do RabbitMQ.
 */
class AnularFaturaDaReservaCancelada
{
    public function __construct(private readonly FaturaService $faturas) {}

    public function handle(ReservationCancelled $event): void
    {
        $this->faturas->cancelForReservation($event->reservation->id);
    }
}
