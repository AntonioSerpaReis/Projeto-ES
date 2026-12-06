<?php

namespace App\Integrations\RabbitMq;

use App\Contracts\EventPublisher;
use App\Support\Eventos\DomainEvent;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;
use Throwable;

/**
 * Publica na exchange topic `splendid.events` com a routing key = `type` do evento.
 * Mensagens persistentes e com confirmação do broker (publisher confirms): se o RabbitMQ não
 * confirmar, lança exceção e o job PublicarEvento volta a tentar.
 */
class RabbitMqEventPublisher implements EventPublisher
{
    public function __construct(private readonly RabbitMqConnector $connector) {}

    public function publish(DomainEvent $event): void
    {
        try {
            $connection = $this->connector->connect();
        } catch (Throwable $e) {
            throw new RuntimeException('RabbitMQ indisponível: '.$e->getMessage(), previous: $e);
        }

        try {
            $channel = $connection->channel();
            $this->connector->declareExchange($channel);
            $channel->confirm_select();

            $nacked = false;
            $channel->set_nack_handler(function () use (&$nacked) {
                $nacked = true;
            });

            $channel->basic_publish(new AMQPMessage($event->toJson(), [
                'content_type' => 'application/json',
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                'message_id' => $event->id,
                'type' => $event->type,
                'timestamp' => $event->occurredAt->getTimestamp(),
            ]), $this->connector->exchange(), $event->type);

            $channel->wait_for_pending_acks(5.0);

            if ($nacked) {
                throw new RuntimeException("O RabbitMQ recusou o evento {$event->type} ({$event->id}).");
            }

            $channel->close();
        } finally {
            $connection->close();
        }
    }
}
