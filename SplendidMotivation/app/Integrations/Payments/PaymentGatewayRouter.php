<?php

namespace App\Integrations\Payments;

use App\Contracts\PaymentGateway;
use App\Integrations\Eupago\EupagoPaymentGateway;
use App\Integrations\Stripe\StripePaymentGateway;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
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
        return match ($charge->method) {
            'credit_card' => $this->stripe->charge($charge),
            'mbway', 'reference' => $this->eupago->charge($charge),
            default => throw new InvalidArgumentException("Meio de pagamento desconhecido: {$charge->method}."),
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
