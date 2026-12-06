<?php

namespace App\Integrations\RabbitMq;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;

/**
 * Ligação AMQP ao RabbitMQ (config/rabbitmq.php) e declaração da exchange topic `splendid.events`.
 * A declaração é idempotente: a exchange também é criada pelo `rabbitmq-init` do Docker Compose.
 */
class RabbitMqConnector
{
    /**
     * @param  array{host: string, port: int, user: string, password: string, vhost: string, timeout: int, exchange: array{name: string, type: string}}  $config
     */
    public function __construct(private readonly array $config) {}

    public function connect(float $readWriteTimeout = 10.0, int $heartbeat = 0): AMQPStreamConnection
    {
        return new AMQPStreamConnection(
            host: $this->config['host'],
            port: $this->config['port'],
            user: $this->config['user'],
            password: $this->config['password'],
            vhost: $this->config['vhost'],
            connection_timeout: (float) $this->config['timeout'],
            read_write_timeout: $readWriteTimeout,
            keepalive: true,
            heartbeat: $heartbeat,
        );
    }

    public function exchange(): string
    {
        return $this->config['exchange']['name'];
    }

    public function declareExchange(AMQPChannel $channel): void
    {
        $channel->exchange_declare($this->exchange(), $this->config['exchange']['type'], false, true, false);
    }
}
