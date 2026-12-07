<?php

namespace App\Events\Pagamentos;

use App\Models\DepositSettlement;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Proposta de acerto criada depois da devolução (`payment.settlement_proposed`), ou aprovada pelo Admin:
 * no estado `proposed` o cliente é avisado do detalhe e do prazo para contestar; no estado `review`
 * o Admin é avisado de que tem danos para aprovar.
 */
class SettlementProposed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public DepositSettlement $settlement) {}
}
