<?php

namespace App\Http\Requests\Pagamentos;

use App\Http\Requests\Utilizadores\Concerns\NormalizesContactFields;
use App\Rules\Nif;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * Corpo de POST /checkout (pagamentosopenapi_1.yaml): dados de contacto, levantamento ou entrega,
 * meio de pagamento e aceitação dos termos e da caução.
 */
class ProcessarCheckoutRequest extends FormRequest
{
    use NormalizesContactFields;

    public function authorize(): bool
    {
        return true;
    }

    /** NIF só com algarismos e telemóvel em E.164, como no perfil (para a verificação de "já usado"). */
    protected function prepareForValidation(): void
    {
        $contact = $this->input('contact_details');

        if (! is_array($contact)) {
            return;
        }

        if (isset($contact['nif']) && is_scalar($contact['nif'])) {
            $contact['nif'] = preg_replace('/\D+/u', '', (string) $contact['nif']);
        }

        if (isset($contact['phone']) && is_scalar($contact['phone'])) {
            $contact['phone'] = $this->normalizePhone((string) $contact['phone']);
        }

        $this->merge(['contact_details' => $contact]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $userId = $this->user()->id;

        return [
            'contact_details' => ['required', 'array'],
            'contact_details.name' => ['required', 'string', 'max:255'],
            'contact_details.email' => ['required', 'string', 'email', 'max:255'],
            'contact_details.phone' => [
                'required', 'string', (new Phone)->international(), 'max:20',
                Rule::unique('users', 'phone')->ignore($userId),
            ],
            'contact_details.nif' => ['required', 'string', 'max:20', new Nif, Rule::unique('users', 'nif')->ignore($userId)],

            'delivery_method' => ['required', 'string', Rule::in(['pickup', 'delivery'])],
            'pickup_datetime' => ['nullable', 'required_if:delivery_method,pickup', 'date', 'after:now'],

            'delivery' => ['nullable', 'required_if:delivery_method,delivery', 'array'],
            'delivery.address' => ['required_if:delivery_method,delivery', 'string', 'max:500'],
            'delivery.postal_code' => ['required_if:delivery_method,delivery', 'string', 'max:20'],
            'delivery.city' => ['required_if:delivery_method,delivery', 'string', 'max:255'],
            'delivery.latitude' => ['required_if:delivery_method,delivery', 'numeric', 'between:-90,90'],
            'delivery.longitude' => ['required_if:delivery_method,delivery', 'numeric', 'between:-180,180'],
            'delivery.scheduled_at' => ['required_if:delivery_method,delivery', 'date', 'after:now'],
            // Recolha no fim do aluguer (opcional): cria uma paragem `collection` para o Staff.
            'delivery.collection_scheduled_at' => ['nullable', 'date', 'after:delivery.scheduled_at'],
            'delivery.notes' => ['nullable', 'string', 'max:1000'],

            'payment_method' => ['required', 'string', Rule::in(['mbway', 'reference', 'credit_card'])],
            'terms_accepted' => ['required', 'accepted'],
            'deposit_authorized' => ['required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'contact_details' => 'dados de contacto',
            'contact_details.name' => 'nome',
            'contact_details.email' => 'email',
            'contact_details.phone' => 'telemóvel',
            'contact_details.nif' => 'NIF',
            'delivery_method' => 'método de entrega',
            'pickup_datetime' => 'data de levantamento',
            'delivery' => 'dados de entrega',
            'delivery.address' => 'morada de entrega',
            'delivery.postal_code' => 'código postal',
            'delivery.city' => 'localidade',
            'delivery.latitude' => 'latitude',
            'delivery.longitude' => 'longitude',
            'delivery.scheduled_at' => 'data de entrega',
            'delivery.collection_scheduled_at' => 'data de recolha',
            'delivery.notes' => 'notas',
            'payment_method' => 'meio de pagamento',
            'terms_accepted' => 'aceitação dos termos',
            'deposit_authorized' => 'autorização da caução',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contact_details.phone.unique' => 'Este telemóvel já está associado a outra conta.',
            'contact_details.nif.unique' => 'Este NIF já está associado a outra conta.',
            'terms_accepted.accepted' => 'Tem de aceitar os termos e condições.',
            'deposit_authorized.accepted' => 'Tem de autorizar a caução.',
        ];
    }
}
