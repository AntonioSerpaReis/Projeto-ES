<?php

namespace App\Http\Requests\Pagamentos;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\Rules\Phone;

/** POST /api/v1/acertos/{id}/pagamento (pagamentosopenapi_1.yaml): pagar o que ficou em dívida. */
class PagarDividaRequest extends FormRequest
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
            'payment_method' => ['required', 'string', Rule::in(['mbway', 'reference', 'credit_card'])],
            // Token do Stripe.js (pm_... ou tok_...). Nunca o número do cartão.
            'card_token' => ['nullable', 'required_if:payment_method,credit_card', 'string', 'max:255', 'regex:/^(pm|tok)_[A-Za-z0-9_]+$/'],
            'mbway_phone' => ['nullable', 'required_if:payment_method,mbway', 'string', 'max:20', (new Phone)->international()],
        ];
    }

    public function attributes(): array
    {
        return [
            'payment_method' => 'meio de pagamento',
            'card_token' => 'token do cartão',
            'mbway_phone' => 'telemóvel MB WAY',
        ];
    }
}
