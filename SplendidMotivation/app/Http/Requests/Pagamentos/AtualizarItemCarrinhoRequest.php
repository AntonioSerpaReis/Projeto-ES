<?php

namespace App\Http\Requests\Pagamentos;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Corpo de PATCH /carrinho/{id} (pagamentosopenapi_1.yaml): só os campos enviados mudam.
 */
class AtualizarItemCarrinhoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // a posse do item é verificada no controller (404)
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'quantity' => ['required_without_all:start_date,end_date', 'integer', 'min:1', 'max:999'],
            'start_date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:today'],
            'end_date' => array_filter([
                'sometimes', 'date_format:Y-m-d',
                $this->has('start_date') ? 'after_or_equal:start_date' : 'after_or_equal:today',
            ]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'quantity' => 'quantidade',
            'start_date' => 'data de início',
            'end_date' => 'data de fim',
        ];
    }
}
