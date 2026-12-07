<?php

namespace App\Http\Requests\Logistica;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/**
 * POST /api/v1/reservas/{id}/devolucao (logisticaopenapi_2.yaml). Aceita JSON ou multipart/form-data
 * (com as fotografias da avaria em `items[n][damage_photos][]`). Os valores da caução retida
 * (`deposit_returned`, `deposit_retained_amount`) são sempre calculados no servidor.
 *
 * Danos cobrados (`damage_fee` > 0) têm de ficar comprovados: pelo menos um item com avaria, e cada
 * avaria com descrição e com pelo menos uma fotografia (o cliente vê-as antes de a caução ser capturada).
 */
class RegistarDevolucaoRequest extends FormRequest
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
            'returned_at' => ['nullable', 'date', 'before_or_equal:now'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.equipment_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.condition_status' => ['required', 'in:good,damaged'],
            'items.*.damage_type' => ['nullable', 'required_if:items.*.condition_status,damaged', 'string', 'max:100'],
            'items.*.damage_notes' => ['nullable', 'string', 'max:255'],
            'items.*.severity' => ['nullable', 'in:low,medium,high'],
            'items.*.damage_photo_url' => ['nullable', 'url', 'max:255'],
            'items.*.damage_photos' => ['nullable', 'array', 'max:5'],
            'items.*.damage_photos.*' => ['image', 'mimes:jpeg,png,webp', 'max:8192'],
            'items.*.send_to_maintenance' => ['sometimes', 'boolean'],
            'late_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'damage_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'deposit_returned' => ['sometimes', 'boolean'],
            'deposit_retained_amount' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ((float) $this->input('damage_fee', 0) <= 0 || $validator->errors()->isNotEmpty()) {
                return;
            }

            $damaged = array_filter((array) $this->input('items', []), fn ($line) => ($line['condition_status'] ?? null) === 'damaged');

            if ($damaged === []) {
                $validator->errors()->add('damage_fee', __('Para cobrar danos, marca o item com avaria.'));

                return;
            }

            foreach (array_keys($damaged) as $i) {
                if (blank($this->input("items.{$i}.damage_notes"))) {
                    $validator->errors()->add("items.{$i}.damage_notes", __('Descreve a avaria: o cliente vê esta descrição antes de pagar.'));
                }

                $photos = array_filter((array) $this->file("items.{$i}.damage_photos", []), fn ($f) => $f instanceof UploadedFile);

                if ($photos === [] && blank($this->input("items.{$i}.damage_photo_url"))) {
                    $validator->errors()->add("items.{$i}.damage_photos", __('Junta pelo menos uma fotografia da avaria.'));
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'items.*.damage_type.required_if' => __('Indica o tipo de avaria.'),
            'returned_at.before_or_equal' => __('A data de devolução não pode ser no futuro.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'returned_at' => 'data de devolução',
            'items' => 'itens',
            'items.*.equipment_id' => 'equipamento',
            'items.*.quantity' => 'quantidade',
            'items.*.condition_status' => 'estado',
            'items.*.damage_type' => 'tipo de avaria',
            'items.*.damage_notes' => 'descrição da avaria',
            'items.*.severity' => 'gravidade',
            'items.*.damage_photos' => 'fotografias',
            'items.*.damage_photos.*' => 'fotografia',
            'late_fee' => 'taxa de atraso',
            'damage_fee' => 'valor dos danos',
        ];
    }
}
