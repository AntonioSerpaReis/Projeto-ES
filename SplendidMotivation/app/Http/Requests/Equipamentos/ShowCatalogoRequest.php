<?php

namespace App\Http\Requests\Equipamentos;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Período opcional de GET /catalogo/{id}: com start_date e end_date devolve available_quantity.
 */
class ShowCatalogoRequest extends FormRequest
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
            'start_date' => ['sometimes', 'date_format:Y-m-d', 'required_with:end_date'],
            'end_date' => ['sometimes', 'date_format:Y-m-d', 'required_with:start_date', 'after_or_equal:start_date'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => __('Parâmetros de consulta inválidos.'),
            'errors' => $validator->errors(),
        ], 400));
    }
}
