<?php

namespace App\Http\Requests\Equipamentos;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PUT /categorias/{id} (Admin): só os campos enviados são alterados.
 */
class UpdateCategoryRequest extends FormRequest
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
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'required', 'string', 'max:255', 'alpha_dash', Rule::unique('categories', 'slug')->ignore((int) $this->route('id'))],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_visible' => ['sometimes', 'boolean'],
        ];
    }
}
