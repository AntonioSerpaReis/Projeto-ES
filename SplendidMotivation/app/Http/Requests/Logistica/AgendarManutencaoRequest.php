<?php

namespace App\Http\Requests\Logistica;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** POST /api/v1/manutencoes (logisticaopenapi_2.yaml). */
class AgendarManutencaoRequest extends FormRequest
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
            'equipment_id' => ['required', 'integer'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'type' => ['required', 'in:preventive,corrective'],
            'description' => ['required', 'string', 'max:1000'],
            'status' => ['sometimes', 'in:scheduled,in_progress'],
            'started_at' => ['required', 'date'],
            'expected_end_at' => ['nullable', 'date', 'after_or_equal:started_at'],
            'devolution_item_id' => ['nullable', 'integer', 'exists:devolution_items,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'equipment_id' => 'equipamento',
            'quantity' => 'quantidade',
            'type' => 'tipo',
            'description' => 'motivo',
            'status' => 'estado',
            'started_at' => 'data de entrada',
            'expected_end_at' => 'previsão',
            'devolution_item_id' => 'avaria',
        ];
    }
}
