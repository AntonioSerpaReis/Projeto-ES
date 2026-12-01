<?php

namespace App\Http\Requests\Pagamentos;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query de GET /checkout (pagamentosopenapi_1.yaml).
 */
class ResumoCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'delivery_method' => ['sometimes', 'string', Rule::in(['pickup', 'delivery'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['delivery_method' => 'método de entrega'];
    }
}
