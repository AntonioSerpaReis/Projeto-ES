<?php

namespace App\Support\Eventos;

use App\Contracts\EventPublisher;

/**
 * Barramento sem broker (EVENT_BUS=sync): entrega o evento logo aos consumidores de
 * config('rabbitmq.consumers'), com as mesmas routing keys e o mesmo controlo de duplicados.
 * Usado nos testes e em ambientes sem RabbitMQ.
 */
class SyncEventPublisher implements EventPublisher
{
    public function __construct(private readonly EventRouter $router) {}

    public function publish(DomainEvent $event): void
    {
        $this->router->dispatch($event);
    }
}
