<?php

namespace App\Http\Resources\Pagamentos;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schema `Payment` (reservasopenapi_1.yaml / pagamentosopenapi_1.yaml).
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reservations_id' => $this->reservations_id,
            'type' => $this->type,
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'payment_method' => $this->payment_method,
            'card_brand' => $this->card_brand,
            'card_last4' => $this->card_last4,
            'transaction_reference' => $this->transaction_reference,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
