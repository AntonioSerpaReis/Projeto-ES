<?php

namespace App\Integrations\E2e;

use App\Contracts\PaymentGateway;
use App\Exceptions\Pagamentos\InvalidWebhookSignatureException;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\RefundResult;
use App\Support\Pagamentos\SavedCardCharge;
use App\Support\Pagamentos\WebhookNotification;
use Illuminate\Support\Str;

/**
 * Gateway falso para os testes E2E (PAYMENT_GATEWAY=e2e, só em local/testing): sem rede nem chaves.
 * - cartão e MB WAY: aprovados logo ("Visa •••• 4242");
 * - Multibanco: referência gerada, fica `pending` (o webhook nunca chega);
 * - caução, capturas, libertações e reembolsos: sempre aceites.
 */
class E2ePaymentGateway implements PaymentGateway
{
    public function charge(PaymentCharge $charge): PaymentResult
    {
        $ref = 'e2e_'.Str::lower(Str::random(10));

        if ($charge->method === 'reference') {
            return new PaymentResult(PaymentResult::PENDING, $ref, multibanco: [
                'entity' => '12345',
                'reference' => '999 '.random_int(100, 999).' '.random_int(100, 999),
                'amount' => round($charge->amount + $charge->deposit, 2),
            ]);
        }

        $card = $charge->method === 'credit_card';

        return new PaymentResult(
            PaymentResult::COMPLETED,
            $ref,
            $charge->deposit > 0 ? $ref.'_deposit' : null,
            depositStatus: $card && $charge->deferDeposit ? PaymentResult::DEFERRED : null,
            gatewayCustomerId: $card ? ($charge->gatewayCustomerId ?? 'cus_e2e') : null,
            paymentMethodId: $card ? (string) $charge->cardToken : null,
            cardBrand: $card ? 'visa' : null,
            cardLast4: $card ? '4242' : null,
        );
    }

    public function chargeSavedCard(SavedCardCharge $charge): PaymentResult
    {
        return new PaymentResult(PaymentResult::COMPLETED, 'e2e_saved_'.Str::lower(Str::random(8)));
    }

    public function releaseDeposit(string $method, string $reference): void {}

    public function captureDeposit(string $method, string $reference, float $amount): void {}

    public function refund(string $method, string $reference, float $amount, string $idempotencyKey): RefundResult
    {
        return new RefundResult(RefundResult::COMPLETED, 'e2e_refund_'.Str::lower(Str::random(8)));
    }

    public function parseWebhook(string $provider, string $payload, array $headers): WebhookNotification
    {
        throw new InvalidWebhookSignatureException('Webhooks desligados nos testes E2E.');
    }
}
