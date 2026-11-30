<?php

namespace App\Http\Resources\Equipamentos;

use App\Models\Equipment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schema `Equipment` do contrato equipamentosopenapi_1.yaml.
 *
 * @mixin Equipment
 */
class EquipmentResource extends JsonResource
{
    /** O contrato devolve o objeto diretamente (sem "data"). */
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $available = $this->resource->getAttributes()['available_quantity'] ?? null;

        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
                'description' => $this->category->description,
                'is_visible' => (bool) $this->category->is_visible,
                'created_at' => $this->category->created_at?->toIso8601String(),
                'updated_at' => $this->category->updated_at?->toIso8601String(),
            ]),
            'name' => $this->name,
            'slug' => $this->slug,
            'image_url' => $this->image_url,
            'description' => $this->description,
            'daily_rate' => (float) $this->daily_rate,
            'stock_total' => (int) $this->stock_total,
            // só presente quando a consulta traz um período
            $this->mergeWhen($available !== null, ['available_quantity' => (int) $available]),
            'security_deposit' => (float) $this->security_deposit,
            'is_active' => (bool) $this->is_active,
            'reference' => $this->reference,
            'dimensions' => $this->dimensions,
            'weight' => $this->weight !== null ? (float) $this->weight : null,
            'specs' => $this->specs,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
