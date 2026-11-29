<?php

namespace App\Services\Equipamentos;

use App\Models\Maintenance;
use App\Models\User;

/**
 * Consultas de manutenções usadas por outros domínios.
 */
class MaintenanceQueryService
{
    /** O staff tem manutenções registadas? (histórico do equipamento) */
    public function hasRecords(User $user): bool
    {
        return Maintenance::query()->where('staff_id', $user->id)->exists();
    }
}
