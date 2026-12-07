<?php

namespace App\Http\Requests\Equipamentos;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/** GET /api/v1/admin/equipamentos/{id}/calendario (equipamentosopenapi_1.yaml): até 93 dias. */
class CalendarioRequest extends FormRequest
{
    public const MAX_DAYS = 93;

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
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (Carbon::parse($this->input('from'))->diffInDays(Carbon::parse($this->input('to'))) + 1 > self::MAX_DAYS) {
                $validator->errors()->add('to', __('Escolhe um período de no máximo :days dias.', ['days' => self::MAX_DAYS]));
            }
        }];
    }

    public function attributes(): array
    {
        return ['from' => 'data de início', 'to' => 'data de fim'];
    }
}
