<?php

namespace App\Jobs\Eventos;

use App\Contracts\EventHandler;
use App\Support\Eventos\DomainEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Entrega um evento de domínio ao handler de um consumidor (config('rabbitmq.consumers')), uma só vez:
 * o `id` do evento é gravado em `processed_events` na mesma transação que os efeitos do handler.
 * Se o handler falhar, nada fica gravado e a fila volta a tentar. Emails e SMS saem depois do commit.
 */
class ProcessarEvento implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    /**
     * @param  array<string, mixed>  $event  DomainEvent::toArray()
     */
    public function __construct(public string $consumer, public array $event) {}

    public function handle(): void
    {
        $event = DomainEvent::fromArray($this->event);
        // Os nomes das filas têm pontos (notificacoes.alertar): não se pode usar a notação config('a.b.c').
        $handlerClass = ((array) config('rabbitmq.consumers', []))[$this->consumer]['handler'] ?? null;

        if (! is_string($handlerClass) || ! is_subclass_of($handlerClass, EventHandler::class)) {
            throw new RuntimeException("Consumidor de eventos desconhecido: {$this->consumer}");
        }

        /** @var EventHandler $handler */
        $handler = app($handlerClass);

        DB::transaction(function () use ($event, $handler) {
            $inserted = DB::table('processed_events')->insertOrIgnore([
                'event_id' => $event->id,
                'consumer' => $this->consumer,
                'type' => $event->type,
                'processed_at' => now(),
            ]);

            if ($inserted === 0) {
                return; // já tratado (o RabbitMQ entregou a mensagem outra vez)
            }

            $handler->consume($event);
        });
    }
}
