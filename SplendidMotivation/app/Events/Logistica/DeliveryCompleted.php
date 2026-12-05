<?php

namespace App\Events\Logistica;

use App\Models\Delivery;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Paragem concluída pelo Staff (`delivery.completed`): entrega feita ou equipamento recolhido.
 * Na Fase 6 passa a ser publicado no RabbitMQ (exchange splendid.events).
 */
class DeliveryCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Delivery $delivery) {}
}
