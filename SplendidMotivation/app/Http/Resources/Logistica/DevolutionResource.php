<?php

namespace App\Http\Resources\Logistica;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Devolution (logisticaopenapi_2.yaml, tabelas `devolutions` e `devolution_items`). */
class DevolutionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'staff_id' => $this->staff_id,
            'rental_id' => $this->rental_id,
            'returned_at' => $this->returned_at?->toIso8601String(),
            'late_fee' => (float) $this->late_fee,
            'deposit_returned' => (bool) $this->deposit_returned,
            'damage_fee' => $this->damage_fee === null ? null : (float) $this->damage_fee,
            'deposit_retained_amount' => $this->deposit_retained_amount === null ? null : (float) $this->deposit_retained_amount,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'items' => DevolutionItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
