<?php

use App\Listeners\Logistica\RetirarParagensDaReservaTerminada;
use App\Listeners\Notificacoes\AlertarUtilizador;
use App\Listeners\Pagamentos\AcertarCaucaoNaDevolucao;
use App\Listeners\Pagamentos\AnularFaturaDaReservaCancelada;
use App\Listeners\Pagamentos\FalharPagamentosDaReservaExpirada;
use App\Listeners\Reservas\ConfirmReservationOnPayment;
use App\Listeners\Web\EnviarParaWebSocket;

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
        // Alertar Utilizador (microserviço Autenticação e Notificações): consome todos os eventos.
        'notificacoes.alertar' => [
            'bindings' => ['#'],
            'handler' => AlertarUtilizador::class,
        ],
        // Reservas API: confirma a reserva quando o pagamento é confirmado.
        'reservas.pagamentos' => [
            'bindings' => ['payment.confirmed'],
            'handler' => ConfirmReservationOnPayment::class,
        ],
        // Gerir Logística: tira as paragens por fazer das reservas canceladas ou expiradas.
        'logistica.reservas' => [
            'bindings' => ['reservation.cancelled', 'reservation.expired'],
            'handler' => RetirarParagensDaReservaTerminada::class,
        ],
        // Pagamentos API: anula a fatura da reserva cancelada.
        'pagamentos.anular-fatura' => [
            'bindings' => ['reservation.cancelled'],
            'handler' => AnularFaturaDaReservaCancelada::class,
        ],
        // Pagamentos API: dá como falhadas as tentativas a meio de uma reserva expirada.
        'pagamentos.falhar-pendentes' => [
            'bindings' => ['reservation.expired'],
            'handler' => FalharPagamentosDaReservaExpirada::class,
        ],
        // Pagamentos API: acerto final da caução depois da devolução (libertar, capturar ou cobrar o excedente).
        'pagamentos.acerto' => [
            'bindings' => ['reservation.completed'],
            'handler' => AcertarCaucaoNaDevolucao::class,
        ],
        // Web EAPI: envia ao browser, pelo WebSocket (Reverb), as notificações novas e o estado das reservas.
        'web.tempo-real' => [
            'bindings' => ['notification.created', 'reservation.*'],
            'handler' => EnviarParaWebSocket::class,
        ],
    ],

];
