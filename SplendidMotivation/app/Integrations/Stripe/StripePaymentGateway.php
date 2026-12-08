<?php

namespace App\Integrations\Stripe;

use App\Contracts\PaymentGateway;
use App\Exceptions\Pagamentos\InvalidWebhookSignatureException;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\RefundResult;
use App\Support\Pagamentos\SavedCardCharge;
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
 * - Aluguer: PaymentIntent cobrado de imediato. O cartão fica guardado no cliente do Stripe
 *   (`setup_future_usage = off_session`) para a caução ser cativada ou renovada mais tarde.
 * - Caução: PaymentIntent com `capture_method = manual` (fica cativada). Uma cativação só vale cerca de
 *   7 dias (5 sem o cliente presente), por isso, se a reserva começa mais tarde, a cativação é adiada
 *   (CaucaoService) e feita com o cartão guardado; durante o aluguer é renovada antes de expirar.
 * - Acerto final: captura parcial ou total da caução, ou libertação; danos acima da caução cobram-se
 *   no cartão guardado.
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
        $this->assertCard($charge->method);

        if (blank($charge->cardToken)) {
            return PaymentResult::failed(__('Falta o token do cartão.'));
        }

        $stripe = $this->stripe();
        $key = $charge->idempotencyKey;
        $depositIntent = null;

        try {
            $customerId = $charge->gatewayCustomerId ?? $stripe->customers->create([
                'email' => $charge->customerEmail,
                'metadata' => ['user_id' => (string) $charge->customerId],
            ], ['idempotency_key' => "{$key}-customer"])->id;

            $paymentMethodId = $this->paymentMethodFrom((string) $charge->cardToken, $key);
            $attached = $stripe->paymentMethods->attach($paymentMethodId, ['customer' => $customerId], ['idempotency_key' => "{$key}-attach"]);
            // Marca e últimos 4 dígitos para mostrar "Visa •••• 4242" (nunca o número completo).
            $card = [$attached->card->brand ?? null, $attached->card->last4 ?? null];

            $holdNow = $charge->deposit > 0 && ! $charge->deferDeposit;

            if ($holdNow) {
                $depositIntent = $this->createIntent($charge, $customerId, $paymentMethodId, $charge->deposit, 'deposit', 'manual');

                if ($depositIntent->status !== PaymentIntent::STATUS_REQUIRES_CAPTURE) {
                    $this->cancelQuietly($depositIntent->id);

                    return PaymentResult::failed(__('Não foi possível cativar a caução no cartão.'), $depositIntent->id);
                }
            }

            $paymentIntent = $this->createIntent($charge, $customerId, $paymentMethodId, $charge->amount, 'payment', 'automatic');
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

        $depositStatus = $charge->deposit > 0 && $charge->deferDeposit ? PaymentResult::DEFERRED : null;

        return match ($paymentIntent->status) {
            PaymentIntent::STATUS_SUCCEEDED => new PaymentResult(
                PaymentResult::COMPLETED, $paymentIntent->id, $depositIntent?->id,
                depositStatus: $depositStatus, gatewayCustomerId: $customerId, paymentMethodId: $paymentMethodId,
                cardBrand: $card[0], cardLast4: $card[1],
            ),
            // Raro com cartão: o Stripe confirma depois por webhook (payment_intent.succeeded).
            PaymentIntent::STATUS_PROCESSING => new PaymentResult(
                PaymentResult::PENDING, $paymentIntent->id, $depositIntent?->id,
                depositStatus: $depositStatus, gatewayCustomerId: $customerId, paymentMethodId: $paymentMethodId,
                cardBrand: $card[0], cardLast4: $card[1],
            ),
            default => $this->failAndRelease($paymentIntent->id, $depositIntent?->id),
        };
    }

    public function chargeSavedCard(SavedCardCharge $charge): PaymentResult
    {
        try {
            $intent = $this->stripe()->paymentIntents->create([
                'amount' => (int) round($charge->amount * 100),
                'currency' => 'eur',
                'customer' => $charge->customerId,
                'payment_method' => $charge->paymentMethodId,
                'payment_method_types' => ['card'],
                'capture_method' => $charge->capture ? 'automatic' : 'manual',
                'off_session' => true,
                'confirm' => true,
                'description' => $charge->description,
                'metadata' => [
                    'reservation_id' => (string) $charge->reservationId,
                    'type' => $charge->type,
                ],
            ], ['idempotency_key' => $charge->idempotencyKey]);
        } catch (CardException $e) {
            return PaymentResult::failed($this->declineMessage($e->getDeclineCode() ?? $e->getStripeCode()));
        } catch (ApiErrorException $e) {
            throw new PaymentGatewayException('Stripe: '.$e->getMessage(), PaymentGatewayException::UNAVAILABLE, $e);
        }

        $ok = $charge->capture
            ? $intent->status === PaymentIntent::STATUS_SUCCEEDED
            : $intent->status === PaymentIntent::STATUS_REQUIRES_CAPTURE;

        if (! $ok) {
            $this->cancelQuietly($intent->id);

            return PaymentResult::failed(__('O banco recusou a operação no cartão guardado.'), $intent->id);
        }

        return new PaymentResult(PaymentResult::COMPLETED, $intent->id, $charge->capture ? null : $intent->id);
    }

    public function releaseDeposit(string $method, string $reference): void
    {
        $this->assertCard($method);

        try {
            $intent = $this->stripe()->paymentIntents->retrieve($reference);

            // Já libertada, expirada ou capturada: não há nada a libertar.
            if ($intent->status !== PaymentIntent::STATUS_REQUIRES_CAPTURE) {
                return;
            }

            $this->stripe()->paymentIntents->cancel($reference);
        } catch (ApiErrorException $e) {
            throw new PaymentGatewayException('Stripe: '.$e->getMessage(), PaymentGatewayException::UNAVAILABLE, $e);
        }
    }

    public function captureDeposit(string $method, string $reference, float $amount): void
    {
        $this->assertCard($method);

        try {
            $this->stripe()->paymentIntents->capture($reference, [
                'amount_to_capture' => (int) round($amount * 100),
            ], ['idempotency_key' => "capture-{$reference}"]);
        } catch (ApiErrorException $e) {
            // Já capturada (ex.: a transação que gravou a captura falhou e o acerto volta a ser tentado,
            // depois das 24 h da chave de idempotência ou com outro valor): não há nada a fazer.
            if ($this->alreadyCaptured($reference)) {
                return;
            }

            throw new PaymentGatewayException('Stripe: '.$e->getMessage(), PaymentGatewayException::UNAVAILABLE, $e);
        }
    }

    private function alreadyCaptured(string $reference): bool
    {
        try {
            return $this->stripe()->paymentIntents->retrieve($reference)->status === PaymentIntent::STATUS_SUCCEEDED;
        } catch (ApiErrorException) {
            return false;
        }
    }

    public function refund(string $method, string $reference, float $amount, string $idempotencyKey): RefundResult
    {
        $this->assertCard($method);

        try {
            $refund = $this->stripe()->refunds->create([
                'payment_intent' => $reference,
                'amount' => (int) round($amount * 100),
                'reason' => 'requested_by_customer',
            ], ['idempotency_key' => $idempotencyKey]);
        } catch (ApiErrorException $e) {
            // Erros de pedido (ex.: já reembolsado, valor acima do pago) não se resolvem a repetir.
            if ($e->getHttpStatus() !== null && $e->getHttpStatus() >= 400 && $e->getHttpStatus() < 500 && $e->getHttpStatus() !== 429) {
                return new RefundResult(RefundResult::FAILED, null, $e->getMessage());
            }

            throw new PaymentGatewayException('Stripe: '.$e->getMessage(), PaymentGatewayException::UNAVAILABLE, $e);
        }

        return match ($refund->status) {
            'succeeded' => new RefundResult(RefundResult::COMPLETED, $refund->id),
            'failed', 'canceled' => new RefundResult(RefundResult::FAILED, $refund->id, $refund->failure_reason ?? null),
            default => new RefundResult(RefundResult::PENDING, $refund->id),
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
            'payment_intent.payment_failed' => WebhookNotification::FAILED,
            'payment_intent.canceled' => WebhookNotification::CANCELED,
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
            // O cartão fica guardado para cativar/renovar a caução e cobrar danos sem o cliente presente.
            'setup_future_usage' => 'off_session',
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
            report($e); // fica cativada até expirar se não der para libertar agora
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

    private function assertCard(string $method): void
    {
        if ($method !== 'credit_card') {
            throw new InvalidArgumentException("O Stripe só trata pagamentos com cartão ({$method}).");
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
