<?php

namespace App\Http\Requests\Reservas;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Corpo de POST /reservas/{id}/cancelar (reservasopenapi_1.yaml).
 */
class CancelarReservaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // a posse da reserva é verificada no controller (403)
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:255'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reason' => 'motivo',
            'comment' => 'comentário',
        ];
    }
}
