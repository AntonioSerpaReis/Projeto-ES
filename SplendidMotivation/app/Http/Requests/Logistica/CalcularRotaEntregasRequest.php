<?php

namespace App\Http\Requests\Logistica;

use Illuminate\Foundation\Http\FormRequest;

class CalcularRotaEntregasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'delivery_ids' => ['required', 'array', 'min:1'],
            'delivery_ids.*' => ['required', 'integer', 'distinct', 'exists:deliveries,id'],
            'origin' => ['nullable', 'array'],
            'origin.lat' => ['required_with:origin', 'numeric', 'between:-90,90'],
            'origin.lng' => ['required_with:origin', 'numeric', 'between:-180,180'],
            'origin.label' => ['nullable', 'string', 'max:120'],
            'profile' => ['nullable', 'string', 'in:driving-car,driving-hgv,cycling-regular,foot-walking'],
        ];
    }
}
