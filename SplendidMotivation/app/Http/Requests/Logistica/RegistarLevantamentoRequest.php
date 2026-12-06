<?php

namespace App\Http\Requests\Logistica;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** POST /api/v1/reservas/{id}/levantamento (logisticaopenapi_2.yaml). */
class RegistarLevantamentoRequest extends FormRequest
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
            'items_verification' => ['required', 'array', 'min:1'],
            'items_verification.*.equipment_id' => ['required', 'integer'],
            'items_verification.*.checked' => ['required', 'boolean'],
            'id_document_type' => ['required', 'in:cc,passport'],
            'id_document_number' => ['required', 'string', 'max:50'],
            'pickup_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'items_verification' => 'verificação dos itens',
            'items_verification.*.equipment_id' => 'equipamento',
            'items_verification.*.checked' => 'verificado',
            'id_document_type' => 'tipo de documento',
            'id_document_number' => 'n.º do documento',
            'pickup_notes' => 'notas',
        ];
    }
}
