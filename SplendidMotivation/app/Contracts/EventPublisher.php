<?php

namespace App\Contracts;

use App\Support\Eventos\DomainEvent;

/**
 * Publica um evento de domínio no barramento de eventos (RabbitMQ, exchange topic `splendid.events`).
 * Implementações: RabbitMqEventPublisher (AMQP) e SyncEventPublisher (sem broker: testes).
 */
interface EventPublisher
{
    /**
     * @throws \RuntimeException o broker não está disponível (o job PublicarEvento volta a tentar)
     */
    public function publish(DomainEvent $event): void;
}
