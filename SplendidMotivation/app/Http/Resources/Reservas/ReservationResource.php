<?php

namespace App\Http\Resources\Reservas;

use App\Models\Reservation;
use App\Services\Reservas\ReservaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schema `Reservation` do contrato reservasopenapi_1.yaml (com os itens).
 *
 * @mixin Reservation
 */
class ReservationResource extends JsonResource
{
    /** O contrato devolve o objeto (ou a lista) diretamente, sem "data". */
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => ReservaService::reference($this->id),
            'user_id' => $this->user_id,
            'total_amount' => (float) $this->total_amount,
            'status' => $this->status,
            'delivery_method' => $this->delivery_method,
            'pickup_datetime' => $this->pickup_datetime?->toIso8601String(),
            'delivery_address' => $this->delivery_address,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'items' => ReservationItemResource::collection($this->relationLoaded('items') ? $this->items : collect())
                ->resolve($request),
        ];
    }
}
