<?php

namespace App\Events\Logistica;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Avaria registada na devolução (`equipment.damaged`). Com `maintenance_id` quando o Staff enviou o
 * equipamento para manutenção (fica indisponível no catálogo até a manutenção ser concluída).
 */
class EquipmentDamaged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $reservationId,
        public int $devolutionItemId,
        public int $equipmentId,
        public int $quantity,
        public ?string $severity,
        public ?int $maintenanceId,
    ) {}
}
