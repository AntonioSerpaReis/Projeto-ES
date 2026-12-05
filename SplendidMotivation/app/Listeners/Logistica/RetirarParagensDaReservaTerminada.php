<?php

namespace App\Listeners\Logistica;

use App\Events\Reservas\ReservationCancelled;
use App\Events\Reservas\ReservationExpired;
use App\Services\Logistica\EntregaService;

/**
 * Logística: consome `reservation.cancelled` e `reservation.expired` e tira as entregas/recolhas por
 * fazer ao Staff (o equipamento não sai do armazém). Idempotente. Na Fase 6 passa a ler do RabbitMQ.
 */
class RetirarParagensDaReservaTerminada
{
    public function __construct(private readonly EntregaService $entregas) {}

    public function handle(ReservationCancelled|ReservationExpired $event): void
    {
        $this->entregas->unassignForReservation($event->reservation->id);
    }
}
