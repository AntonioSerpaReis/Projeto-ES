<?php

namespace App\Events\Pagamentos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A caução no cartão não está garantida (`payment.deposit_failed`): a cativação adiada ou a renovação
 * foi recusada, ou a cativação expirou. O Staff tem de pedir outro meio ao cliente antes da entrega.
 * Na Fase 6 passa a ser publicado no RabbitMQ (exchange splendid.events) e gera uma notificação.
 */
class DepositHoldLost implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $reservationId,
        public float $amount,
        public ?string $reason = null,
    ) {}
}
