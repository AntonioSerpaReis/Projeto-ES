<?php

namespace App\Http\Requests\Utilizadores;

use App\Http\Requests\Utilizadores\Concerns\NormalizesContactFields;
use App\Rules\Nif;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompletarPerfilRequest extends FormRequest
{
    use NormalizesContactFields;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeContactFields();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $userId = $this->user()->id;

        return [
            'nif' => ['required', 'string', new Nif, Rule::unique('users', 'nif')->ignore($userId)],
            'phone' => [
                'required',
                'string',
                'regex:/^\+\d{9,15}$/',
                Rule::unique('users', 'phone')->ignore($userId),
            ],
            'terms' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Indica um número de telemóvel válido (ex.: +351 912 345 678).',
            'terms.accepted' => 'Tens de aceitar os Termos e Condições e a Política de Privacidade.',
        ];
    }
}
