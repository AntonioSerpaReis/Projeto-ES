<?php

namespace App\Http\Requests\Notificacoes;

use App\Services\Notificacoes\NotificacaoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListNotificacoesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // a rota já exige autenticação; só se listam as notificações do próprio
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::in(NotificacaoService::TYPES)],
            // Na query string chega como texto: aceita true/false e 1/0.
            'is_read' => ['sometimes', Rule::in(['true', 'false', '1', '0', true, false, 1, 0])],
        ];
    }

    /**
     * @return array{type?: string, is_read?: bool}
     */
    public function filters(): array
    {
        $filters = [];

        if ($this->filled('type')) {
            $filters['type'] = (string) $this->input('type');
        }
        if ($this->has('is_read')) {
            $filters['is_read'] = $this->boolean('is_read');
        }

        return $filters;
    }
}
