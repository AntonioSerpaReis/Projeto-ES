<?php

namespace Tests\Fakes;

use App\Contracts\EventPublisher;
use App\Support\Eventos\DomainEvent;

/**
 * Barramento falso: guarda os eventos publicados (não os entrega a ninguém).
 */
class FakeEventPublisher implements EventPublisher
{
    /** @var array<int, DomainEvent> */
    public array $published = [];

    public function publish(DomainEvent $event): void
    {
        $this->published[] = $event;
    }

    /** @return array<int, DomainEvent> */
    public function ofType(string $type): array
    {
        return array_values(array_filter($this->published, fn (DomainEvent $e) => $e->type === $type));
    }
}
