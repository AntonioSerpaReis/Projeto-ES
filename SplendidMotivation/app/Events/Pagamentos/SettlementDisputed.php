<?php

namespace App\Events\Pagamentos;

use App\Models\DepositSettlement;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * O cliente contestou o acerto (`payment.settlement_disputed`): nada é cobrado até o Admin decidir.
 */
class SettlementDisputed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public DepositSettlement $settlement) {}
}
