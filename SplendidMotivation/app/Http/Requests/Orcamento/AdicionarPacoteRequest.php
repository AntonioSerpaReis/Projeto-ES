<?php

namespace App\Http\Requests\Orcamento;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** POST /api/v1/assistente-ia/adicionar-carrinho (orcamentoiaopenapi_1.yaml). */
class AdicionarPacoteRequest extends FormRequest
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
            'package_items' => ['required', 'array', 'min:1', 'max:20'],
            'package_items.*.equipment_id' => ['required', 'integer', 'exists:equipment,id'],
            'package_items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'package_items.*.start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'package_items.*.end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:package_items.*.start_date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'package_items' => 'pacote',
            'package_items.*.equipment_id' => 'equipamento',
            'package_items.*.quantity' => 'quantidade',
            'package_items.*.start_date' => 'data de início',
            'package_items.*.end_date' => 'data de fim',
        ];
    }
}
