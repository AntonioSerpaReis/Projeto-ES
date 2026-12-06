<?php

namespace App\Listeners\Logistica;

use App\Contracts\EventHandler;
use App\Services\Logistica\EntregaService;
use App\Support\Eventos\DomainEvent;

/**
 * Logística: consumidor da fila `logistica.reservas` do RabbitMQ (`reservation.cancelled` e
 * `reservation.expired`): tira as entregas/recolhas por fazer ao Staff (o equipamento não sai do
 * armazém). Idempotente.
 */
class RetirarParagensDaReservaTerminada implements EventHandler
{
    public function __construct(private readonly EntregaService $entregas) {}

    public function consume(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');

        if ($reservationId !== null && in_array($event->type, ['reservation.cancelled', 'reservation.expired'], true)) {
            $this->entregas->unassignForReservation($reservationId);
        }
    }
}
