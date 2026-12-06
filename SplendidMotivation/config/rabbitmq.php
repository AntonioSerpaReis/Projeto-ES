<?php

use App\Listeners\Notificacoes\AlertarUtilizador;

/*
|--------------------------------------------------------------------------
| RabbitMQ (eventos de domínio)
|--------------------------------------------------------------------------
|
| Ligação AMQP (php-amqplib) usada para publicar e consumir os eventos
| user.*, reservation.*, payment.*, delivery.*, schedule.* na exchange topic splendid.events.
| Formato de cada mensagem: { "id": uuid, "type": "reservation.confirmed", "occurred_at": ISO8601, "data": {...} };
| a routing key é o `type`.
|
*/

return [

    // rabbitmq: publica na exchange e o consumidor (`php artisan rabbitmq:consume`) entrega aos consumidores.
    // sync: sem RabbitMQ (testes e produção até haver broker): entrega logo aos mesmos consumidores, pela fila do Laravel.
    'driver' => env('EVENT_BUS', 'rabbitmq'),

    'host' => env('RABBITMQ_HOST', 'rabbitmq'),
    'port' => (int) env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'splendid'),
    'password' => env('RABBITMQ_PASSWORD', 'splendid'),
    'vhost' => env('RABBITMQ_VHOST', 'splendid'),
    'timeout' => (int) env('RABBITMQ_TIMEOUT', 5),

    'exchange' => [
        'name' => env('RABBITMQ_EXCHANGE', 'splendid.events'),
        'type' => 'topic',
    ],

    /*
    | Consumidores: uma fila durável por consumidor, ligada à exchange pelas routing keys
    | (`*` = uma palavra, `#` = zero ou mais). Cada mensagem vira um job na fila do Laravel
    | (repetições e failed_jobs) e o `handler` recebe-a uma só vez (tabela processed_events).
    */
    'consumers' => [
        'notificacoes.alertar' => [
            'bindings' => ['reservation.*', 'payment.*', 'delivery.*', 'schedule.*'],
            'handler' => AlertarUtilizador::class,
        ],
    ],

];
