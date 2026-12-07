<?php

namespace App\Http\Resources\Pagamentos;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Acerto da caução (schema DepositSettlement de pagamentosopenapi_1.yaml). Recebe o array já montado pelo
 * SettlementPresenter (que junta as avarias da Logística).
 */
class DepositSettlementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
