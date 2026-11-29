<?php

namespace App\Services\Logistica;

use App\Models\Delivery;
use App\Models\Devolution;
use App\Models\Rental;
use App\Models\User;

/**
 * Consultas do domínio Logística usadas por outros domínios (que não leem estas tabelas diretamente).
 */
class StaffActivityQueryService
{
    /** O staff registou levantamentos, devoluções ou entregas? (histórico operacional) */
    public function hasRecords(User $user): bool
    {
        return Rental::query()->where('staff_id', $user->id)->exists()
            || Devolution::query()->where('staff_id', $user->id)->exists()
            || Delivery::query()->where('staff_id', $user->id)->exists();
    }
}
