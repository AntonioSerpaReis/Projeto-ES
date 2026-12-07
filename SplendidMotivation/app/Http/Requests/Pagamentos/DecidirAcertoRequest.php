<?php

namespace App\Http\Requests\Pagamentos;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** POST /api/v1/admin/acertos/{id}/decisao (pagamentosopenapi_1.yaml). Os valores só podem baixar (Service). */
class DecidirAcertoRequest extends FormRequest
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
            'late_fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'damage_fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return ['late_fee' => 'taxa de atraso', 'damage_fee' => 'valor dos danos', 'note' => 'nota'];
    }
}
