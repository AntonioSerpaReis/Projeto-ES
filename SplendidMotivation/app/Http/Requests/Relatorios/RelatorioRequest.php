<?php

namespace App\Http\Requests\Relatorios;

use App\Support\Relatorios\Periodo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros dos relatórios do Admin (relatoriosopenapi_1.yaml): `period`, `from`/`to` (com `period=custom`)
 * e `equipment_id`. Usado pela API e pelas páginas Dashboard e Relatórios financeiros.
 */
class RelatorioRequest extends FormRequest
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
        $today = now((string) config('app.display_timezone'))->toDateString();

        return [
            'period' => ['sometimes', Rule::in(array_keys(Periodo::OPTIONS))],
            'from' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', "before_or_equal:{$today}"],
            'to' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from', "before_or_equal:{$today}"],
            'equipment_id' => ['nullable', 'integer', 'exists:equipment,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'from.required_if' => __('Indica a data de início.'),
            'to.required_if' => __('Indica a data de fim.'),
            'to.after_or_equal' => __('A data de fim tem de ser depois da data de início.'),
        ];
    }

    public function attributes(): array
    {
        return ['period' => 'período', 'from' => 'data de início', 'to' => 'data de fim', 'equipment_id' => 'equipamento'];
    }

    public function periodo(string $default): Periodo
    {
        return Periodo::make((string) ($this->validated('period') ?? $default), $this->validated('from'), $this->validated('to'));
    }

    public function equipmentId(): ?int
    {
        $id = $this->validated('equipment_id');

        return $id === null ? null : (int) $id;
    }
}
