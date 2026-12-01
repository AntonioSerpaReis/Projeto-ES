<?php

namespace App\Http\Requests\Pagamentos;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Corpo de POST /carrinho (pagamentosopenapi_1.yaml).
 */
class AdicionarItemCarrinhoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // autenticação na rota; o carrinho é sempre o do utilizador autenticado
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'equipment_id' => ['required', 'integer', 'exists:equipment,id'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:999'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'equipment_id' => 'equipamento',
            'quantity' => 'quantidade',
            'start_date' => 'data de início',
            'end_date' => 'data de fim',
        ];
    }
}
