<?php

namespace App\Http\Requests\Utilizadores;

use App\Services\Utilizadores\UserSyncService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros de GET /utilizadores (utilizadoresopenapi_1.yaml).
 */
class ListUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // o papel admin é verificado pelo middleware role:admin
    }

    /**
     * Aceita ?include_deleted=true/false além de 1/0.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('include_deleted')) {
            $value = filter_var($this->query('include_deleted'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $this->merge(['include_deleted' => $value ?? $this->query('include_deleted')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['sometimes', Rule::in(UserSyncService::ROLES)],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'include_deleted' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
