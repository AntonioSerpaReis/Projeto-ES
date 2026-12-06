<?php

namespace App\Listeners\Pagamentos;

use App\Contracts\EventHandler;
use App\Services\Pagamentos\FaturaService;
use App\Support\Eventos\DomainEvent;

/**
 * Pagamentos API: consumidor da fila `pagamentos.anular-fatura` do RabbitMQ (`reservation.cancelled`):
 * anula a fatura em vigor (o valor pago é reembolsado). Idempotente.
 */
class AnularFaturaDaReservaCancelada implements EventHandler
{
    public function __construct(private readonly FaturaService $faturas) {}

    public function consume(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');

        if ($reservationId !== null && $event->type === 'reservation.cancelled') {
            $this->faturas->cancelForReservation($reservationId);
        }
    }
}
