<?php

namespace App\Support\Eventos;

use App\Jobs\Eventos\ProcessarEvento;

/**
 * Entrega um evento aos consumidores de config('rabbitmq.consumers') cujas routing keys o apanham.
 * Cada entrega é um job ProcessarEvento na fila do Laravel (repetições, failed_jobs).
 * Usado pelo consumidor do RabbitMQ (uma fila de cada vez) e pelo SyncEventPublisher (todas).
 */
class EventRouter
{
    /** @return array<int, string> nomes dos consumidores interessados no tipo */
    public function consumersFor(string $type): array
    {
        $names = [];

        foreach ((array) config('rabbitmq.consumers', []) as $name => $consumer) {
            if (TopicMatcher::matchesAny((array) ($consumer['bindings'] ?? []), $type)) {
                $names[] = (string) $name;
            }
        }

        return $names;
    }

    /** Entrega a todos os consumidores interessados (barramento síncrono, sem broker). */
    public function dispatch(DomainEvent $event): void
    {
        foreach ($this->consumersFor($event->type) as $consumer) {
            $this->dispatchTo($consumer, $event);
        }
    }

    /** Entrega a um consumidor (mensagem lida da fila dele no RabbitMQ). */
    public function dispatchTo(string $consumer, DomainEvent $event): void
    {
        ProcessarEvento::dispatch($consumer, $event->toArray());
    }
}
