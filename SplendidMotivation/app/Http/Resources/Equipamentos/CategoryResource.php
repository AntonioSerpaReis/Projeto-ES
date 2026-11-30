<?php

namespace App\Http\Resources\Equipamentos;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schema `Category` do contrato equipamentosopenapi_1.yaml.
 *
 * @mixin Category
 */
class CategoryResource extends JsonResource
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
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'is_visible' => (bool) $this->is_visible,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
