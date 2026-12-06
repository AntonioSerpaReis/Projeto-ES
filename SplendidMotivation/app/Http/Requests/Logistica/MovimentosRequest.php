<?php

namespace App\Http\Requests\Logistica;

use App\Services\Logistica\MovimentosService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/** GET /api/v1/movimentos e página /ops/levantamentos (logisticaopenapi_2.yaml). */
class MovimentosRequest extends FormRequest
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
        ];
    }

    /** Dia pedido no fuso de quem usa o site; por omissão, hoje. */
    public function day(): Carbon
    {
        $date = $this->validated('date');

        return $date
            ? Carbon::createFromFormat('!Y-m-d', $date, config('app.display_timezone'))
            : MovimentosService::today();
    }

    public function attributes(): array
    {
        return ['date' => 'data'];
    }
}
