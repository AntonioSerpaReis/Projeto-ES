<?php

namespace App\Http\Resources\Reservas;

use App\Models\ReservationItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schema `ReservationItem` do contrato reservasopenapi_1.yaml.
 *
 * @mixin ReservationItem
 */
class ReservationItemResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reservation_id' => $this->reservation_id,
            'equipment_id' => $this->equipment_id,
            'equipment_name' => $this->getAttribute('equipment_name'),
            'quantity' => (int) $this->quantity,
            'price_per_day' => (float) $this->price_per_day,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
