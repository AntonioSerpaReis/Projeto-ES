<?php

namespace App\Listeners\Pagamentos;

use App\Contracts\EventHandler;
use App\Services\Pagamentos\AcertoCaucaoService;
use App\Support\Eventos\DomainEvent;

/**
 * Pagamentos API: consumidor da fila `pagamentos.acerto` do RabbitMQ (`reservation.completed`): faz o
 * acerto final da caução com o valor decidido na devolução. Recebe cada evento uma só vez; se o gateway
 * falhar, o job volta a tentar.
 */
class AcertarCaucaoNaDevolucao implements EventHandler
{
    public function __construct(private readonly AcertoCaucaoService $acertos) {}

    public function consume(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');
        $userId = $event->int('user_id');

        if ($event->type !== 'reservation.completed' || $reservationId === null || $userId === null) {
            return;
        }

        $this->acertos->settle($reservationId, $userId, (float) ($event->data['amount_due'] ?? 0));
    }
}
