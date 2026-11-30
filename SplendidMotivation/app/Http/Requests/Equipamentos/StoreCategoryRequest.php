<?php

namespace App\Http\Requests\Equipamentos;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /categorias (Admin).
 */
class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:admin no middleware
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['is_visible' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:255', 'alpha_dash', 'unique:categories,slug'],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_visible' => ['boolean'],
        ];
    }
}
