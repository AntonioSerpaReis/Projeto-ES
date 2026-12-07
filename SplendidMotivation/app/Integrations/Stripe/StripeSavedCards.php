<?php

namespace App\Integrations\Stripe;

use App\Contracts\SavedCards;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Support\Pagamentos\SavedCard;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Cartões (PaymentMethods do tipo `card`) associados a um cliente do Stripe.
 */
class StripeSavedCards implements SavedCards
{
    private ?StripeClient $client;

    public function __construct(private readonly ?string $secret, ?StripeClient $client = null)
    {
        $this->client = $client;
    }

    public function list(string $customerId): array
    {
        try {
            $methods = $this->stripe()->customers->allPaymentMethods($customerId, ['type' => 'card', 'limit' => 100]);
        } catch (ApiErrorException $e) {
            throw new PaymentGatewayException('Stripe: '.$e->getMessage(), PaymentGatewayException::UNAVAILABLE, $e);
        }

        $cards = [];

        foreach ($methods->data as $method) {
            $cards[] = new SavedCard(
                id: $method->id,
                brand: $method->card->brand ?? null,
                last4: $method->card->last4 ?? null,
                expMonth: isset($method->card->exp_month) ? (int) $method->card->exp_month : null,
                expYear: isset($method->card->exp_year) ? (int) $method->card->exp_year : null,
            );
        }

        return $cards;
    }

    public function detach(string $paymentMethodId): void
    {
        try {
            $this->stripe()->paymentMethods->detach($paymentMethodId);
        } catch (ApiErrorException $e) {
            throw new PaymentGatewayException('Stripe: '.$e->getMessage(), PaymentGatewayException::UNAVAILABLE, $e);
        }
    }

    private function stripe(): StripeClient
    {
        if (blank($this->secret)) {
            throw new PaymentGatewayException('Falta STRIPE_SECRET no .env.', PaymentGatewayException::NOT_CONFIGURED);
        }

        return $this->client ??= new StripeClient((string) $this->secret);
    }
}
