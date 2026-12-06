<?php

namespace App\Http\Resources\Logistica;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** DevolutionItem (logisticaopenapi_2.yaml, tabela `devolution_items`). */
class DevolutionItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'equipment_id' => $this->equipment_id,
            'devolutions_id' => $this->devolutions_id,
            'condition_status' => $this->condition_status,
            'quantity' => (int) $this->quantity,
            'damage_type' => $this->damage_type,
            'damage_notes' => $this->damage_notes,
            'severity' => $this->severity,
            'damage_photo_url' => $this->damage_photo_url,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
