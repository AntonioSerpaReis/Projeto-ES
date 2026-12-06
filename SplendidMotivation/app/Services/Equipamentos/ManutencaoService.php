<?php

namespace App\Services\Equipamentos;

use App\Models\Maintenance;

/**
 * Manutenções de equipamentos (tabela `maintenances`). Uma manutenção `scheduled` ou `in_progress`
 * tira as unidades do stock disponível (CatalogoService) até ser concluída.
 */
class ManutencaoService
{
    /**
     * Manutenção corretiva aberta na devolução de um equipamento avariado: começa já (`in_progress`).
     */
    public function openCorrective(int $staffId, int $equipmentId, int $quantity, string $description): Maintenance
    {
        return Maintenance::query()->create([
            'staff_id' => $staffId,
            'equipment_id' => $equipmentId,
            'quantity' => max(1, $quantity),
            'type' => 'corrective',
            'description' => $description,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);
    }
}
