<?php

namespace App\Http\Requests\Logistica;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** GET /api/v1/manutencoes e página /admin/manutencao (logisticaopenapi_2.yaml). */
class ListarManutencoesRequest extends FormRequest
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
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:preventive,corrective'],
            'status' => ['nullable', 'in:scheduled,in_progress,completed'],
        ];
    }

    /** @return array{search?: string|null, type?: string|null, status?: string|null} */
    public function filters(): array
    {
        return $this->only(['search', 'type', 'status']);
    }

    public function attributes(): array
    {
        return ['search' => 'pesquisa', 'type' => 'tipo', 'status' => 'estado'];
    }
}
