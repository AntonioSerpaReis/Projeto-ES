<?php

namespace App\Listeners\Pagamentos;

use App\Contracts\EventHandler;
use App\Services\Pagamentos\PagamentoService;
use App\Support\Eventos\DomainEvent;

/**
 * Pagamentos API: consumidor da fila `pagamentos.falhar-pendentes` do RabbitMQ (`reservation.expired`):
 * dá como falhadas as tentativas de pagamento que ficaram a meio (ex.: MB WAY não aceite). Idempotente.
 */
class FalharPagamentosDaReservaExpirada implements EventHandler
{
    public function __construct(private readonly PagamentoService $pagamentos) {}

    public function consume(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');

        if ($reservationId !== null && $event->type === 'reservation.expired') {
            $this->pagamentos->failPending($reservationId);
        }
    }
}
