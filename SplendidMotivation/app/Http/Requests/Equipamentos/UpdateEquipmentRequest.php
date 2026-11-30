<?php

namespace App\Http\Requests\Equipamentos;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PUT /catalogo/{id} (Admin) — schema EquipmentUpdate (todos os campos opcionais).
 */
class UpdateEquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:admin no middleware
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = (int) $this->route('id');

        return [
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('equipment', 'slug')->ignore($id)],
            'image_url' => ['sometimes', 'nullable', 'url', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'daily_rate' => ['sometimes', 'required', 'numeric', 'min:0'],
            'stock_total' => ['sometimes', 'required', 'integer', 'min:0'],
            'security_deposit' => ['sometimes', 'required', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:50', Rule::unique('equipment', 'reference')->ignore($id)],
            'dimensions' => ['sometimes', 'nullable', 'string', 'max:100'],
            'weight' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'specs' => ['sometimes', 'nullable', 'array'],
        ];
    }
}
