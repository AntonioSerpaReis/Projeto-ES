<?php

namespace App\Events\Pagamentos;

use App\Models\DepositSettlement;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * O Admin decidiu um acerto contestado (`payment.settlement_decided`): o cliente é avisado do valor final.
 */
class SettlementDecided implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public DepositSettlement $settlement) {}
}
