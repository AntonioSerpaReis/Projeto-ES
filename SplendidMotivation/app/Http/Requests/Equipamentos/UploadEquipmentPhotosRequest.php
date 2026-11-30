<?php

namespace App\Http\Requests\Equipamentos;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Fotos do equipamento (popup Adicionar/Editar equipamento): PNG ou JPG, até 5 MB cada.
 */
class UploadEquipmentPhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:admin no middleware
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'photos' => ['required', 'array', 'min:1', 'max:8'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }
}
