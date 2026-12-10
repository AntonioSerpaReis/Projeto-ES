<?php

namespace App\Http\Requests\Logistica;

use App\Rules\Nif;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** POST /api/v1/reservas/{id}/levantamento (logisticaopenapi_2.yaml). */
class RegistarLevantamentoRequest extends FormRequest
{
    /** Formatos aceites: Cartão de Cidadão "12345678 9 ZZ1"; passaporte com 6 a 9 letras/números. */
    private const DOCUMENT_FORMATS = [
        'cc' => '/^\d{8}\s?\d\s?[A-Z0-9]{2}\d$/i',
        'passport' => '/^[A-Z0-9]{6,9}$/i',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** NIF só com os algarismos (o Staff pode escrever "123 456 789"). */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('client_nif'))) {
            $this->merge(['client_nif' => preg_replace('/\s+/', '', $this->input('client_nif'))]);
        }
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
            'id_document_number' => ['required', 'string', 'max:50', function (string $attribute, mixed $value, Closure $fail) {
                $format = self::DOCUMENT_FORMATS[$this->input('id_document_type')] ?? null;
                if ($format !== null && is_string($value) && ! preg_match($format, trim($value))) {
                    $fail($this->input('id_document_type') === 'cc'
                        ? __('O n.º do Cartão de Cidadão tem o formato 12345678 9 ZZ1.')
                        : __('O n.º do passaporte tem de ter 6 a 9 letras ou algarismos.'));
                }
            }],
            'client_nif' => ['required', 'string', new Nif],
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
            'client_nif' => 'NIF do cliente',
            'pickup_notes' => 'notas',
        ];
    }
}
