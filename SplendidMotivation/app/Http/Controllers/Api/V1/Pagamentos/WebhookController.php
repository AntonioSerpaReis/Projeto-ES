<?php

namespace App\Http\Controllers\Api\V1\Pagamentos;

use App\Contracts\PaymentGateway;
use App\Exceptions\Pagamentos\InvalidWebhookSignatureException;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Services\Pagamentos\PagamentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * POST /pagamentos/webhooks/stripe e /pagamentos/webhooks/eupago: confirmação dos pagamentos pelos
 * gateways. Sem sessão nem CSRF: a autenticação é a assinatura de cada pedido, verificada sempre
 * sobre o corpo original (sem segredo configurado, o pedido é recusado).
 */
class WebhookController extends Controller
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PagamentoService $pagamentos,
    ) {}

    public function stripe(Request $request): JsonResponse
    {
        return $this->handle('stripe', $request);
    }

    public function eupago(Request $request): JsonResponse
    {
        return $this->handle('eupago', $request);
    }

    private function handle(string $provider, Request $request): JsonResponse
    {
        try {
            $notification = $this->gateway->parseWebhook($provider, $request->getContent(), [
                'stripe-signature' => $request->header('Stripe-Signature'),
                'x-signature' => $request->header('X-Signature'),
                'x-initialization-vector' => $request->header('X-Initialization-Vector'),
            ]);
        } catch (InvalidWebhookSignatureException $e) {
            Log::warning("Webhook {$provider} recusado: {$e->getMessage()}", ['ip' => $request->ip()]);

            return response()->json(['message' => __('Assinatura inválida.')], 400);
        } catch (PaymentGatewayException $e) {
            report($e); // falta o segredo no .env: o gateway volta a tentar mais tarde

            return response()->json(['message' => __('Webhook não configurado.')], 503);
        }

        $processed = $this->pagamentos->handleWebhook($notification);

        return response()->json(['received' => true, 'duplicate' => ! $processed]);
    }
}
