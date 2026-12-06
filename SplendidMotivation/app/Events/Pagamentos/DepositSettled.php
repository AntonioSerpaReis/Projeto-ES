<?php

namespace App\Events\Pagamentos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Acerto final da caução feito (`payment.deposit_settled`): quanto foi cobrado, devolvido ao cliente e
 * o que ficou em dívida (sem cartão guardado ou cobrança recusada).
 */
class DepositSettled implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $reservationId,
        public int $userId,
        public string $paymentMethod,
        public float $deposit,
        public float $charged,
        public float $returned,
        public float $outstanding,
    ) {}
}
