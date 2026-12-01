<?php

namespace App\Events\Pagamentos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Pagamento recusado, cancelado ou expirado no gateway (`payment.failed`). A reserva continua
 * `pending` até expirar o bloqueio, para o cliente poder tentar outro meio de pagamento.
 * Na Fase 6 passa a ser publicado no RabbitMQ (exchange splendid.events).
 */
class PaymentFailed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $reservationId,
        public string $paymentMethod,
        public ?string $reason = null,
    ) {}
}
