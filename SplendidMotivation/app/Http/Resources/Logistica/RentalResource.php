<?php

namespace App\Http\Resources\Logistica;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Rental (logisticaopenapi_2.yaml, tabela `rentals`). */
class RentalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'staff_id' => $this->staff_id,
            'reservation_id' => $this->reservation_id,
            'picked_up_at' => $this->picked_up_at?->toIso8601String(),
            'status' => $this->status,
            'id_document_type' => $this->id_document_type,
            'id_document_number' => $this->id_document_number,
            'pickup_notes' => $this->pickup_notes,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
