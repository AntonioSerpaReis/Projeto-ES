<?php

namespace App\Http\Requests\Utilizadores;

use App\Rules\Nif;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompletarPerfilRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Normaliza antes de validar: "123 456 789" → "123456789", "912 345 678" → "+351912345678".
     */
    protected function prepareForValidation(): void
    {
        $nif = preg_replace('/\s+/', '', (string) $this->input('nif'));
        $phone = preg_replace('/[\s\-().]+/', '', (string) $this->input('phone'));

        if (preg_match('/^[29]\d{8}$/', $phone)) {
            $phone = '+351'.$phone;
        } elseif (str_starts_with($phone, '00')) {
            $phone = '+'.substr($phone, 2);
        }

        $this->merge(['nif' => $nif, 'phone' => $phone]);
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
