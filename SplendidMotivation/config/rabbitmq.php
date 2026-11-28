<?php

/*
|--------------------------------------------------------------------------
| RabbitMQ (eventos de domínio)
|--------------------------------------------------------------------------
|
| Ligação AMQP (php-amqplib) usada para publicar e consumir os eventos
| user.*, reservation.*, payment.*, ... na exchange topic splendid.events.
| O publicador e os consumidores entram na Fase 6.
|
*/

return [

    'host' => env('RABBITMQ_HOST', 'rabbitmq'),
    'port' => (int) env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'splendid'),
    'password' => env('RABBITMQ_PASSWORD', 'splendid'),
    'vhost' => env('RABBITMQ_VHOST', 'splendid'),

    'exchange' => [
        'name' => env('RABBITMQ_EXCHANGE', 'splendid.events'),
        'type' => 'topic',
    ],

];
