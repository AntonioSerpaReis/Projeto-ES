<?php

namespace App\Jobs\Pagamentos;

use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Services\Pagamentos\ReembolsoService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Processa um reembolso no gateway (Stripe/Eupago). Se o gateway não responder ou faltarem
 * credenciais, o reembolso fica `pending` e o ProcessarReembolsosPendentes tenta de novo.
 */
class ProcessarReembolso implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $refundId) {}

    public function handle(ReembolsoService $reembolsos): void
    {
        try {
            $reembolsos->process($this->refundId);
        } catch (PaymentGatewayException $e) {
            Log::warning('Reembolso por processar no gateway: fica pendente.', [
                'refund_id' => $this->refundId,
                'reason' => $e->getMessage(),
            ]);
        }
    }
}
