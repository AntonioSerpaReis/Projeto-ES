<?php

namespace App\Http\Requests\Equipamentos;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /catalogo (Admin) — schema EquipmentInput.
 */
class StoreEquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:admin no middleware
    }

    /**
     * Valores por omissão do contrato.
     */
    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing([
            'stock_total' => 1,
            'security_deposit' => 0,
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:255', 'unique:equipment,slug'],
            'image_url' => ['sometimes', 'nullable', 'url', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'daily_rate' => ['required', 'numeric', 'min:0'],
            'stock_total' => ['integer', 'min:0'],
            'security_deposit' => ['numeric', 'min:0'],
            'is_active' => ['boolean'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:50', 'unique:equipment,reference'],
            'dimensions' => ['sometimes', 'nullable', 'string', 'max:100'],
            'weight' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'specs' => ['sometimes', 'nullable', 'array'],
        ];
    }
}

