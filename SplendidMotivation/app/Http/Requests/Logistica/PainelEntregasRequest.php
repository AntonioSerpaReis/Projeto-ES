<?php

namespace App\Http\Requests\Logistica;

use App\Services\Logistica\EntregasStaffService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** GET /api/v1/staff/entregas (logisticaopenapi_2.yaml). */
class PainelEntregasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'refresh' => ['sometimes', 'boolean'],
            // API: `order`; páginas (/ops/entregas): `ordem`. hora (por omissão) | otimizada | distancia
            'order' => ['sometimes', Rule::in(EntregasStaffService::ORDERS)],
            'ordem' => ['sometimes', Rule::in(EntregasStaffService::ORDERS)],
            // só entregas ou só recolhas; sem o parâmetro, todas
            'type' => ['sometimes', Rule::in(['delivery', 'collection'])],
            // Admin: de que colaborador ver o painel. API: `staff_id`; páginas: `colaborador`.
            'staff_id' => ['sometimes', 'integer', 'min:1'],
            'colaborador' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /** Colaborador pedido (só o Admin pode escolher outro), ou null. */
    public function collaboratorId(): ?int
    {
        $id = $this->validated('colaborador') ?? $this->validated('staff_id');

        return $id === null ? null : (int) $id;
    }

    public function type(): ?string
    {
        return $this->validated('type');
    }

    /** Ordem das paragens pedida (hora marcada por omissão). */
    public function order(): string
    {
        return (string) ($this->validated('ordem') ?? $this->validated('order') ?? EntregasStaffService::ORDER_TIME);
    }

    /** Dia pedido no fuso de quem usa o site; por omissão, hoje. */
    public function day(): Carbon
    {
        $date = $this->validated('date');

        return $date
            ? Carbon::createFromFormat('!Y-m-d', $date, config('app.display_timezone'))
            : EntregasStaffService::today();
    }

    public function attributes(): array
    {
        return ['date' => 'data', 'order' => 'ordem', 'ordem' => 'ordem', 'staff_id' => 'colaborador', 'colaborador' => 'colaborador'];
    }
}
