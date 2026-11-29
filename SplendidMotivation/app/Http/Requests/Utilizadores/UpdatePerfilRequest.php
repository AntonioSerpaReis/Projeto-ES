<?php

namespace App\Http\Requests\Utilizadores;

use App\Http\Requests\Utilizadores\Concerns\NormalizesContactFields;
use App\Rules\Nif;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PUT /perfil (API) e o formulário da página Perfil: só os campos enviados são alterados.
 * email e role não se alteram aqui (email é a identidade no Auth0; role só o admin).
 */
class UpdatePerfilRequest extends FormRequest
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
            // Dados pessoais
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => [
                'sometimes', 'required', 'string', 'regex:/^\+\d{9,15}$/', 'max:20',
                Rule::unique('users', 'phone')->ignore($userId),
            ],
            'avatar_url' => ['sometimes', 'nullable', 'url', 'max:255'],

            // Dados de faturação (NIF obrigatório: é pedido no completar perfil e usado nas faturas)
            'nif' => ['sometimes', 'required', 'string', new Nif, Rule::unique('users', 'nif')->ignore($userId)],
            'billing_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'country' => ['sometimes', 'nullable', 'string', 'max:255'],

            // Notificações
            'notify_reservations' => ['sometimes', 'boolean'],
            'notify_reminders' => ['sometimes', 'boolean'],
            'notify_promotions' => ['sometimes', 'boolean'],

            // Não editáveis pelo próprio utilizador
            'email' => ['prohibited'],
            'role' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Indica um número de telemóvel válido (ex.: +351 912 345 678).',
            'email.prohibited' => 'O email é gerido pela tua conta (Auth0) e não pode ser alterado aqui.',
            'role.prohibited' => 'Não podes alterar o teu próprio papel.',
        ];
    }
}
