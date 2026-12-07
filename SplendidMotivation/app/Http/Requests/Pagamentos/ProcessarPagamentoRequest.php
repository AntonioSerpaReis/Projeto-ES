<?php

namespace App\Http\Requests\Pagamentos;

use App\Http\Requests\Utilizadores\Concerns\NormalizesContactFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * Corpo de POST /checkout/pagamento (pagamentosopenapi_1.yaml). Os dados do cartão nunca chegam
 * aqui: só o token gerado pelo Stripe.js no browser (PCI-DSS).
 */
class ProcessarPagamentoRequest extends FormRequest
{
    use NormalizesContactFields;

    public function authorize(): bool
    {
        return true; // a posse da reserva é verificada no controller (404)
    }

    protected function prepareForValidation(): void
    {
        if (is_scalar($this->input('mbway_phone')) && $this->input('mbway_phone') !== '') {
            $this->merge(['mbway_phone' => $this->normalizePhone((string) $this->input('mbway_phone'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reservations_id' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', 'string', Rule::in(['mbway', 'reference', 'credit_card'])],
            // Token do Stripe.js: PaymentMethod (pm_...) ou token antigo (tok_...). Nunca o número do cartão.
            'card_token' => ['nullable', 'required_if:payment_method,credit_card', 'string', 'max:255', 'regex:/^(pm|tok)_[A-Za-z0-9_]+$/'],
            'mbway_phone' => ['nullable', 'required_if:payment_method,mbway', 'string', 'max:20', (new Phone)->international()],
            // "Autorizo a cobrança de danos comprovados e do atraso até ao valor da caução."
            'deposit_terms_accepted' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reservations_id' => 'reserva',
            'payment_method' => 'meio de pagamento',
            'card_token' => 'token do cartão',
            'mbway_phone' => 'telemóvel MB WAY',
            'deposit_terms_accepted' => 'autorização da caução',
        ];
    }

    public function messages(): array
    {
        return [
            'deposit_terms_accepted.accepted' => __('Tens de autorizar a cobrança de danos comprovados e do atraso até ao valor da caução.'),
        ];
    }
}
