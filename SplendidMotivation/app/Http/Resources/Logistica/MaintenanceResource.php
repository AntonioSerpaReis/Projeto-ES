<?php

namespace App\Http\Resources\Logistica;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Maintenance (logisticaopenapi_2.yaml, tabela `maintenances`). */
class MaintenanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'staff_id' => $this->staff_id,
            'equipment_id' => $this->equipment_id,
            'equipment_name' => $this->getAttribute('equipment_name'),
            'devolution_item_id' => $this->devolution_item_id,
            'quantity' => (int) $this->quantity,
            'type' => $this->type,
            'description' => $this->description,
            'status' => $this->status,
            'started_at' => $this->started_at?->toIso8601String(),
            'expected_end_at' => $this->expected_end_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cost' => $this->cost === null ? null : (float) $this->cost,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
