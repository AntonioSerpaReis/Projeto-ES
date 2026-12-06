<?php

namespace App\Jobs\Eventos;

use App\Contracts\EventPublisher;
use App\Support\Eventos\DomainEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Publica um evento de domínio no RabbitMQ a partir da fila do Laravel: se o broker estiver em baixo,
 * o pedido do utilizador não falha e a publicação volta a ser tentada (com o mesmo `id`).
 */
class PublicarEvento implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    /** @var array<int, int> */
    public array $backoff = [5, 30, 60, 300];

    /**
     * @param  array<string, mixed>  $event  DomainEvent::toArray()
     */
    public function __construct(public array $event) {}

    public function handle(EventPublisher $publisher): void
    {
        $publisher->publish(DomainEvent::fromArray($this->event));
    }
}
