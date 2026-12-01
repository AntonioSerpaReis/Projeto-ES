<?php

namespace App\Http\Resources\Pagamentos;

use App\Models\CartItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schema `CartItem` (pagamentosopenapi_1.yaml): linha de `cart_items` com o nome, o preço diário e a
 * caução do equipamento (só de leitura, do domínio Equipamentos).
 *
 * @mixin CartItem
 */
class CartItemResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'equipment_id' => $this->equipment_id,
            'equipment_name' => $this->getAttribute('equipment_name'),
            'quantity' => (int) $this->quantity,
            'daily_rate' => (float) $this->getAttribute('daily_rate'),
            'security_deposit' => (float) $this->getAttribute('security_deposit'),
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
