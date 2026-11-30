<?php

namespace App\Http\Requests\Equipamentos;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Filtros de GET /catalogo (equipamentosopenapi_1.yaml). Parâmetros inválidos → 400 (não 422).
 */
class ListCatalogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // catálogo público
    }

    /**
     * Aceita ?category=som (um só) além de ?category=som&category=iluminacao, e available_only=true/false.
     */
    protected function prepareForValidation(): void
    {
        // O PHP só guarda o último de vários ?category=...; lê-os todos da query string (style: form, explode).
        preg_match_all('/(?:^|&)category=([^&]*)/', (string) $this->server('QUERY_STRING'), $matches);
        if (count($matches[1]) > 1) {
            $this->merge(['category' => array_map('urldecode', $matches[1])]);
        } elseif (is_string($this->query('category'))) {
            $this->merge(['category' => [$this->query('category')]]);
        }

        if ($this->has('available_only')) {
            $value = filter_var($this->query('available_only'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $this->merge(['available_only' => $value ?? $this->query('available_only')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category' => ['sometimes', 'array'],
            'category.*' => ['string', 'max:255'],
            'max_price' => ['sometimes', 'numeric', 'min:0'],
            'start_date' => ['date_format:Y-m-d', 'required_with:end_date'],
            'end_date' => ['date_format:Y-m-d', 'required_with:start_date', 'after_or_equal:start_date'],
            'available_only' => ['sometimes', 'boolean'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_by' => ['sometimes', Rule::in(['most_popular', 'price_asc', 'price_desc', 'newest'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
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
