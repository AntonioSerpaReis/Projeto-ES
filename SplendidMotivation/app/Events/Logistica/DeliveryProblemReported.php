<?php

namespace App\Events\Logistica;

use App\Models\Delivery;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Problema reportado numa paragem (`delivery.problem`): o Alertar Utilizador avisa o administrador (Fase 6).
 */
class DeliveryProblemReported implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Delivery $delivery, public string $issue) {}
}
