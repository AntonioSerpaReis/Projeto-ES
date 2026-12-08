<?php

namespace App\Listeners\Pagamentos;

use App\Contracts\EventHandler;
use App\Services\Pagamentos\AcertoCaucaoService;
use App\Support\Eventos\DomainEvent;

/**
 * Pagamentos API: consumidor da fila `pagamentos.acerto` do RabbitMQ (`reservation.completed`): cria a
 * proposta de acerto da caução com os valores da devolução (o cliente pode contestar antes da captura;
 * sem nada a cobrar, a caução é libertada logo). Recebe cada evento uma só vez; se o gateway falhar, o
 * job volta a tentar.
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

        $this->acertos->propose($reservationId, $userId, [
            'devolution_id' => $event->int('devolution_id'),
            'late_fee' => (float) ($event->data['late_fee'] ?? 0),
            'late_fee_suggested' => isset($event->data['late_fee_suggested']) ? (float) $event->data['late_fee_suggested'] : null,
            'damage_fee' => (float) ($event->data['damage_fee'] ?? 0),
        ]);
    }
}
