<?php

namespace App\Http\Requests\Utilizadores;

use Illuminate\Foundation\Http\FormRequest;

/**
 * "Alterar foto" no Perfil: PNG ou JPG, até 2 MB (texto do Figma).
 */
class UpdateAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'avatar' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.required' => 'Escolhe uma fotografia.',
            'avatar.mimes' => 'A fotografia tem de ser PNG ou JPG.',
            'avatar.max' => 'A fotografia não pode ter mais de 2 MB.',
        ];
    }
}
