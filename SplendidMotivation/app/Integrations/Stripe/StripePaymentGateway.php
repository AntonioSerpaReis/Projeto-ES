<?php

namespace App\Integrations\Stripe;

use App\Contracts\PaymentGateway;
use App\Exceptions\Pagamentos\InvalidWebhookSignatureException;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\WebhookNotification;
use InvalidArgumentException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\CardException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Stripe\Webhook;

/**
 * Pagamentos com cartão pelo Stripe (PaymentIntents, test mode em local).
 *
 * O cartão nunca passa pelo servidor: o browser envia só o token do Stripe.js (`pm_...` ou `tok_...`).
 * - Caução: PaymentIntent com `capture_method = manual` (fica cativada; o acerto final captura ou liberta);
 * - Aluguer: PaymentIntent cobrado de imediato.
 * A caução é cativada primeiro: se o aluguer for recusado, a caução é libertada logo.
 * `error_on_requires_action`: cartões que pedem 3-D Secure são recusados em vez de ficarem pendurados
 * (o contrato não tem passo de autenticação).
 */
class StripePaymentGateway implements PaymentGateway
{
    private ?StripeClient $client;

    public function __construct(
        private readonly ?string $secret,
        private readonly ?string $webhookSecret,
        private readonly int $webhookTolerance = 300,
        ?StripeClient $client = null,
    ) {
        $this->client = $client;
    }

    public function charge(PaymentCharge $charge): PaymentResult
    {
        if ($charge->method !== 'credit_card') {
            throw new InvalidArgumentException("O Stripe só trata pagamentos com cartão ({$charge->method}).");
        }

        if (blank($charge->cardToken)) {
            return PaymentResult::failed(__('Falta o token do cartão.'));
        }

        $stripe = $this->stripe();
        $key = $charge->idempotencyKey;
        $depositIntent = null;

        try {
            $customer = $stripe->customers->create([
                'email' => $charge->customerEmail,
                'metadata' => ['user_id' => (string) $charge->customerId],
            ], ['idempotency_key' => "{$key}-customer"]);

            $paymentMethodId = $this->paymentMethodFrom((string) $charge->cardToken, $key);
            $stripe->paymentMethods->attach($paymentMethodId, ['customer' => $customer->id], ['idempotency_key' => "{$key}-attach"]);

            if ($charge->deposit > 0) {
                $depositIntent = $this->createIntent($charge, $customer->id, $paymentMethodId, $charge->deposit, 'deposit', 'manual');

                if ($depositIntent->status !== PaymentIntent::STATUS_REQUIRES_CAPTURE) {
                    $this->cancelQuietly($depositIntent->id);

                    return PaymentResult::failed(__('Não foi possível cativar a caução no cartão.'), $depositIntent->id);
                }
            }

            $paymentIntent = $this->createIntent($charge, $customer->id, $paymentMethodId, $charge->amount, 'payment', 'automatic');
        } catch (CardException $e) {
            if ($depositIntent !== null) {
                $this->cancelQuietly($depositIntent->id);
            }

            return PaymentResult::failed($this->declineMessage($e->getDeclineCode() ?? $e->getStripeCode()));
        } catch (ApiErrorException $e) {
            if ($depositIntent !== null) {
                $this->cancelQuietly($depositIntent->id);
            }

            throw new PaymentGatewayException('Stripe: '.$e->getMessage(), PaymentGatewayException::UNAVAILABLE, $e);
        }

        return match ($paymentIntent->status) {
            PaymentIntent::STATUS_SUCCEEDED => new PaymentResult(PaymentResult::COMPLETED, $paymentIntent->id, $depositIntent?->id),
            // Raro com cartão: o Stripe confirma depois por webhook (payment_intent.succeeded).
            PaymentIntent::STATUS_PROCESSING => new PaymentResult(PaymentResult::PENDING, $paymentIntent->id, $depositIntent?->id),
            default => $this->failAndRelease($paymentIntent->id, $depositIntent?->id),
        };
    }

    public function parseWebhook(string $provider, string $payload, array $headers): WebhookNotification
    {
        if (blank($this->webhookSecret)) {
            throw new PaymentGatewayException('Falta STRIPE_WEBHOOK_SECRET no .env.', PaymentGatewayException::NOT_CONFIGURED);
        }

        $signature = $headers['stripe-signature'] ?? null;

        if (blank($signature)) {
            throw new InvalidWebhookSignatureException('Webhook do Stripe sem assinatura.');
        }

        try {
            $event = Webhook::constructEvent($payload, $signature, (string) $this->webhookSecret, $this->webhookTolerance);
        } catch (SignatureVerificationException|UnexpectedValueException $e) {
            throw new InvalidWebhookSignatureException('Assinatura do webhook do Stripe inválida.', 0, $e);
        }

        $type = match ($event->type) {
            'payment_intent.succeeded' => WebhookNotification::SUCCEEDED,
            'payment_intent.amount_capturable_updated' => WebhookNotification::AUTHORIZED,
            'payment_intent.payment_failed', 'payment_intent.canceled' => WebhookNotification::FAILED,
            default => WebhookNotification::IGNORED,
        };

        if ($type === WebhookNotification::IGNORED) {
            return new WebhookNotification('stripe', $event->id, $type);
        }

        $intent = $event->data->object;
        $amountCents = $type === WebhookNotification::AUTHORIZED ? $intent->amount_capturable : $intent->amount;

        return new WebhookNotification(
            provider: 'stripe',
            eventId: $event->id,
            type: $type,
            reservationId: isset($intent->metadata['reservation_id']) ? (int) $intent->metadata['reservation_id'] : null,
            transactionReference: $intent->id,
            amount: $amountCents === null ? null : $amountCents / 100,
            message: $intent->last_payment_error->message ?? null,
        );
    }

    private function createIntent(PaymentCharge $charge, string $customerId, string $paymentMethodId, float $amount, string $type, string $captureMethod): PaymentIntent
    {
        return $this->stripe()->paymentIntents->create([
            'amount' => (int) round($amount * 100),
            'currency' => 'eur',
            'customer' => $customerId,
            'payment_method' => $paymentMethodId,
            'payment_method_types' => ['card'],
            'capture_method' => $captureMethod,
            'confirm' => true,
            'error_on_requires_action' => true,
            'description' => $type === 'deposit' ? "{$charge->description} · caução" : $charge->description,
            'metadata' => [
                'reservation_id' => (string) $charge->reservationId,
                'type' => $type,
            ],
        ], ['idempotency_key' => "{$charge->idempotencyKey}-{$type}"]);
    }

    /** `pm_...` (Stripe.js atual) usa-se diretamente; `tok_...` (tokens antigos) é convertido. */
    private function paymentMethodFrom(string $token, string $key): string
    {
        if (str_starts_with($token, 'pm_')) {
            return $token;
        }

        return $this->stripe()->paymentMethods->create([
            'type' => 'card',
            'card' => ['token' => $token],
        ], ['idempotency_key' => "{$key}-pm"])->id;
    }

    private function failAndRelease(string $paymentIntentId, ?string $depositIntentId): PaymentResult
    {
        if ($depositIntentId !== null) {
            $this->cancelQuietly($depositIntentId);
        }

        return PaymentResult::failed(__('O pagamento foi recusado pelo banco.'), $paymentIntentId);
    }

    private function cancelQuietly(string $paymentIntentId): void
    {
        try {
            $this->stripe()->paymentIntents->cancel($paymentIntentId);
        } catch (ApiErrorException $e) {
            report($e); // fica cativada até expirar (7 dias) se não der para libertar agora
        }
    }

    private function declineMessage(?string $code): string
    {
        return match ($code) {
            'insufficient_funds' => __('O cartão não tem saldo suficiente.'),
            'expired_card' => __('O cartão está expirado.'),
            'incorrect_cvc', 'invalid_cvc' => __('O código de segurança (CVC) está incorreto.'),
            'incorrect_number', 'invalid_number' => __('O número do cartão está incorreto.'),
            'authentication_required' => __('O cartão exige autenticação adicional (3-D Secure). Tente outro cartão ou outro meio de pagamento.'),
            default => __('O pagamento foi recusado pelo banco.'),
        };
    }

    private function stripe(): StripeClient
    {
        if (blank($this->secret)) {
            throw new PaymentGatewayException('Falta STRIPE_SECRET no .env.', PaymentGatewayException::NOT_CONFIGURED);
        }

        return $this->client ??= new StripeClient((string) $this->secret);
    }
}
