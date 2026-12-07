<?php

namespace App\Events\Pagamentos;

use App\Models\DepositSettlement;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * O cliente pagou o que ficou em dívida depois do acerto (`payment.debt_paid`).
 */
class DebtPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public DepositSettlement $settlement) {}
}
