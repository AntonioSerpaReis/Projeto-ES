<?php

namespace App\Integrations\Payments;

use App\Contracts\PaymentGateway;
use App\Integrations\Eupago\EupagoPaymentGateway;
use App\Integrations\Stripe\StripePaymentGateway;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\RefundResult;
use App\Support\Pagamentos\SavedCardCharge;
use App\Support\Pagamentos\WebhookNotification;
use InvalidArgumentException;

/**
 * Escolhe o fornecedor: cartão → Stripe; MB WAY e Multibanco → Eupago.
 * O resto da aplicação só conhece a interface PaymentGateway.
 */
class PaymentGatewayRouter implements PaymentGateway
{
    public function __construct(
        private readonly StripePaymentGateway $stripe,
        private readonly EupagoPaymentGateway $eupago,
    ) {}

    public function charge(PaymentCharge $charge): PaymentResult
    {
        return $this->for($charge->method)->charge($charge);
    }

    public function chargeSavedCard(SavedCardCharge $charge): PaymentResult
    {
        return $this->stripe->chargeSavedCard($charge);
    }

    public function releaseDeposit(string $method, string $reference): void
    {
        $this->for($method)->releaseDeposit($method, $reference);
    }

    public function captureDeposit(string $method, string $reference, float $amount): void
    {
        $this->for($method)->captureDeposit($method, $reference, $amount);
    }

    public function refund(string $method, string $reference, float $amount, string $idempotencyKey): RefundResult
    {
        return $this->for($method)->refund($method, $reference, $amount, $idempotencyKey);
    }

    private function for(string $method): PaymentGateway
    {
        return match ($method) {
            'credit_card' => $this->stripe,
            'mbway', 'reference' => $this->eupago,
            default => throw new InvalidArgumentException("Meio de pagamento desconhecido: {$method}."),
        };
    }

    public function parseWebhook(string $provider, string $payload, array $headers): WebhookNotification
    {
        return match ($provider) {
            'stripe' => $this->stripe->parseWebhook($provider, $payload, $headers),
            'eupago' => $this->eupago->parseWebhook($provider, $payload, $headers),
            default => throw new InvalidArgumentException("Gateway desconhecido: {$provider}."),
        };
    }
}
