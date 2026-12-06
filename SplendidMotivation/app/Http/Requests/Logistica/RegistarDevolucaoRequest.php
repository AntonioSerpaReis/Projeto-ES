<?php

namespace App\Http\Requests\Logistica;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/v1/reservas/{id}/devolucao (logisticaopenapi_2.yaml). Aceita JSON ou multipart/form-data
 * (com as fotografias da avaria em `items[n][damage_photos][]`). Os valores da caução retida
 * (`deposit_returned`, `deposit_retained_amount`) são sempre calculados no servidor.
 */
class RegistarDevolucaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'returned_at' => ['nullable', 'date', 'before_or_equal:now'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.equipment_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.condition_status' => ['required', 'in:good,damaged'],
            'items.*.damage_type' => ['nullable', 'required_if:items.*.condition_status,damaged', 'string', 'max:100'],
            'items.*.damage_notes' => ['nullable', 'string', 'max:255'],
            'items.*.severity' => ['nullable', 'in:low,medium,high'],
            'items.*.damage_photo_url' => ['nullable', 'url', 'max:255'],
            'items.*.damage_photos' => ['nullable', 'array', 'max:5'],
            'items.*.damage_photos.*' => ['image', 'mimes:jpeg,png,webp', 'max:8192'],
            'items.*.send_to_maintenance' => ['sometimes', 'boolean'],
            'late_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'damage_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'deposit_returned' => ['sometimes', 'boolean'],
            'deposit_retained_amount' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.damage_type.required_if' => __('Indica o tipo de avaria.'),
            'returned_at.before_or_equal' => __('A data de devolução não pode ser no futuro.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'returned_at' => 'data de devolução',
            'items' => 'itens',
            'items.*.equipment_id' => 'equipamento',
            'items.*.quantity' => 'quantidade',
            'items.*.condition_status' => 'estado',
            'items.*.damage_type' => 'tipo de avaria',
            'items.*.damage_notes' => 'descrição da avaria',
            'items.*.severity' => 'gravidade',
            'items.*.damage_photos' => 'fotografias',
            'items.*.damage_photos.*' => 'fotografia',
            'late_fee' => 'taxa de atraso',
            'damage_fee' => 'valor dos danos',
        ];
    }
}
