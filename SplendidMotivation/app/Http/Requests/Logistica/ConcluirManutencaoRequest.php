<?php

namespace App\Http\Requests\Logistica;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** POST /api/v1/manutencoes/{id}/concluir (logisticaopenapi_2.yaml). */
class ConcluirManutencaoRequest extends FormRequest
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
            'completed_at' => ['nullable', 'date', 'before_or_equal:now'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ];
    }

    public function messages(): array
    {
        return ['completed_at.before_or_equal' => __('A data de conclusão não pode ser no futuro.')];
    }

    public function attributes(): array
    {
        return ['completed_at' => 'data de conclusão', 'cost' => 'custo'];
    }
}
