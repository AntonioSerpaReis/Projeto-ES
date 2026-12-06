<?php

namespace App\Events\Equipamentos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Manutenção concluída (`equipment.maintenance_completed`): as unidades voltam ao catálogo.
 */
class MaintenanceCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $maintenanceId,
        public int $equipmentId,
        public int $openedBy,
        public int $completedBy,
    ) {}
}
