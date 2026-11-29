<?php

namespace App\Http\Requests\Utilizadores;

use App\Http\Requests\Utilizadores\Concerns\NormalizesContactFields;
use App\Services\Utilizadores\UserSyncService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PUT /utilizadores/{id} (Admin): nome, telemóvel, papel e reativação. O email é gerido no Auth0.
 */
class AdminUpdateUserRequest extends FormRequest
{
    use NormalizesContactFields;

    public function authorize(): bool
    {
        return true; // role:admin no middleware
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
        $userId = $this->route('user')?->id;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => [
                'sometimes', 'nullable', 'string', 'regex:/^\+\d{9,15}$/', 'max:20',
                Rule::unique('users', 'phone')->ignore($userId),
            ],
            'role' => ['sometimes', Rule::in(UserSyncService::ROLES)],
            'restore' => ['sometimes', 'boolean'],
            'email' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Indica um número de telemóvel válido (ex.: +351 912 345 678).',
            'email.prohibited' => 'O email é gerido no Auth0 e não pode ser alterado aqui.',
        ];
    }
}
