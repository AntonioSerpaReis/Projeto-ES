<?php

namespace App\Events\Logistica;

use App\Models\Delivery;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * O colaborador iniciou a entrega ou a recolha (`delivery.started`): a paragem fica "Em rota".
 */
class DeliveryStarted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Delivery $delivery) {}
}
