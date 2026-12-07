<?php

namespace App\Http\Resources\Pagamentos;

use App\Support\Pagamentos\SavedCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cartão guardado (schema SavedCard de pagamentosopenapi_1.yaml). Recebe `['card' => SavedCard, 'in_use' => bool]`.
 */
class SavedCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SavedCard $card */
        $card = $this->resource['card'];

        return [
            'id' => $card->id,
            'brand' => $card->brand,
            'last4' => $card->last4,
            'exp_month' => $card->expMonth,
            'exp_year' => $card->expYear,
            'in_use' => (bool) $this->resource['in_use'],
        ];
    }
}
