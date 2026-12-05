<?php

namespace App\Listeners\Pagamentos;

use App\Events\Reservas\ReservationExpired;
use App\Services\Pagamentos\PagamentoService;

/**
 * Pagamentos API: consome `reservation.expired` e dá como falhadas as tentativas de pagamento que
 * ficaram a meio (ex.: MB WAY não aceite). Idempotente. Na Fase 6 passa a ler o evento do RabbitMQ.
 */
class FalharPagamentosDaReservaExpirada
{
    public function __construct(private readonly PagamentoService $pagamentos) {}

    public function handle(ReservationExpired $event): void
    {
        $this->pagamentos->failPending($event->reservation->id);
    }
}
