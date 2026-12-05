<?php

namespace App\Http\Requests\Logistica;

use App\Services\Logistica\EntregasStaffService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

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
        ];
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
        return ['date' => 'data'];
    }
}
