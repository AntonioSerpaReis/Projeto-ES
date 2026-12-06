<?php

namespace App\Console\Commands;

use App\Integrations\RabbitMq\RabbitMqConnector;
use App\Support\Eventos\DomainEvent;
use App\Support\Eventos\EventRouter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

/**
 * Consumidor do RabbitMQ: declara a fila durável de cada consumidor de config('rabbitmq.consumers'),
 * liga-a à exchange `splendid.events` pelas routing keys (ex.: `reservation.*`) e passa cada mensagem
 * para a fila do Laravel (job ProcessarEvento). Só confirma (ack) a mensagem depois de o job estar na fila.
 *
 * Corre no serviço `events` do Docker Compose. Se a ligação cair, sai com erro e o contentor reinicia.
 */
class ConsumirEventos extends Command
{
    protected $signature = 'rabbitmq:consume
        {consumer?* : Consumidores a ligar (por omissão, todos os de config/rabbitmq.php)}
        {--max-time=0 : Sair ao fim de N segundos (0 = sem limite)}';

    protected $description = 'Consome os eventos de domínio do RabbitMQ (exchange splendid.events) e entrega-os aos consumidores';

    private bool $stop = false;

    public function handle(RabbitMqConnector $connector, EventRouter $router): int
    {
        $consumers = (array) config('rabbitmq.consumers', []);
        $names = $this->argument('consumer') ?: array_keys($consumers);

        foreach ($names as $name) {
            if (! isset($consumers[$name])) {
                $this->error("Consumidor desconhecido: {$name}");

                return self::FAILURE;
            }
        }

        try {
            $connection = $connector->connect(readWriteTimeout: 130.0, heartbeat: 60);
        } catch (Throwable $e) {
            $this->error('Não foi possível ligar ao RabbitMQ: '.$e->getMessage());

            return self::FAILURE;
        }

        $channel = $connection->channel();
        $connector->declareExchange($channel);
        $channel->basic_qos(0, 10, false);

        foreach ($names as $name) {
            $channel->queue_declare($name, false, true, false, false);

            foreach ((array) $consumers[$name]['bindings'] as $binding) {
                $channel->queue_bind($name, $connector->exchange(), $binding);
            }

            $channel->basic_consume($name, '', false, false, false, false, function (AMQPMessage $message) use ($router, $name) {
                $this->deliver($router, $name, $message);
            });

            $this->info("A consumir a fila {$name} (".implode(', ', $consumers[$name]['bindings']).').');
        }

        $this->trapSignals();
        $deadline = (int) $this->option('max-time') > 0 ? time() + (int) $this->option('max-time') : null;

        try {
            while (! $this->stop && $channel->is_consuming()) {
                if ($deadline !== null && time() >= $deadline) {
                    break;
                }

                try {
                    $channel->wait(null, false, 5);
                } catch (AMQPTimeoutException) {
                    // sem mensagens nos últimos segundos: volta a verificar o sinal de paragem
                }
            }
        } finally {
            $channel->close();
            $connection->close();
        }

        return self::SUCCESS;
    }

    private function deliver(EventRouter $router, string $consumer, AMQPMessage $message): void
    {
        try {
            $event = DomainEvent::fromJson($message->getBody());
        } catch (InvalidArgumentException $e) {
            // Mensagem que nunca vai ser válida: descarta-a (com registo) em vez de a repetir para sempre.
            Log::warning('Mensagem inválida no RabbitMQ descartada.', ['consumer' => $consumer, 'error' => $e->getMessage()]);
            $message->reject(false);

            return;
        }

        try {
            $router->dispatchTo($consumer, $event);
        } catch (Throwable $e) {
            // Não foi possível pôr o job na fila (BD em baixo): devolve a mensagem ao RabbitMQ.
            Log::error('Falha ao entregar o evento do RabbitMQ.', ['consumer' => $consumer, 'event_id' => $event->id, 'error' => $e->getMessage()]);
            $message->nack(true);

            return;
        }

        $message->ack();
        $this->line("{$event->type} ({$event->id}) → {$consumer}");
    }

    private function trapSignals(): void
    {
        if (! extension_loaded('pcntl')) {
            return;
        }

        pcntl_async_signals(true);
        foreach ([SIGTERM, SIGINT] as $signal) {
            pcntl_signal($signal, function () {
                $this->stop = true;
            });
        }
    }
}
