<?php

namespace App\Integrations\Eupago;

use App\Contracts\PaymentGateway;
use App\Exceptions\Pagamentos\InvalidWebhookSignatureException;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\WebhookNotification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * MB WAY e referências Multibanco pelo Eupago (sandbox em local). Documentação: docs.eupago.pt.
 *
 * - MB WAY: POST /api/v1.02/mbway/create (cabeçalho `Authorization: ApiKey ...`). O cliente aceita
 *   na app em ~5 min; a confirmação chega pelo webhook.
 * - Multibanco: POST /clientes/rest_api/multibanco/create (chave também no corpo, `chave`). Devolve
 *   entidade + referência; o pagamento chega pelo webhook.
 * - Webhooks 2.0: corpo JSON assinado em `X-Signature` = base64(HMAC-SHA256(corpo, chave do canal));
 *   opcionalmente encriptado (AES-256-CBC, IV em `X-Initialization-Vector`).
 *
 * No MB WAY e no Multibanco não há cativação: a caução é cobrada junto com o aluguer e devolvida
 * no acerto final.
 */
class EupagoPaymentGateway implements PaymentGateway
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly ?string $webhookSecret,
        private readonly int $timeout = 15,
    ) {}

    public function charge(PaymentCharge $charge): PaymentResult
    {
        return match ($charge->method) {
            'mbway' => $this->mbway($charge),
            'reference' => $this->multibanco($charge),
            default => throw new InvalidArgumentException("O Eupago não trata pagamentos {$charge->method}."),
        };
    }

    public function parseWebhook(string $provider, string $payload, array $headers): WebhookNotification
    {
        if (blank($this->webhookSecret)) {
            throw new PaymentGatewayException('Falta EUPAGO_WEBHOOK_SECRET no .env.', PaymentGatewayException::NOT_CONFIGURED);
        }

        $signature = (string) ($headers['x-signature'] ?? '');
        $expected = base64_encode(hash_hmac('sha256', $payload, (string) $this->webhookSecret, true));

        if ($signature === '' || ! hash_equals($expected, $signature)) {
            throw new InvalidWebhookSignatureException('Assinatura do webhook do Eupago inválida.');
        }

        $body = json_decode($payload, true);

        if (! is_array($body)) {
            throw new InvalidWebhookSignatureException('Webhook do Eupago com corpo ilegível.');
        }

        // Webhook encriptado: `data` (base64) com o mesmo JSON lá dentro.
        if (isset($body['data']) && is_string($body['data'])) {
            $body = $this->decrypt($body['data'], (string) ($headers['x-initialization-vector'] ?? ''));
        }

        $tx = $body['transaction'] ?? $body['transactions'] ?? null;

        if (! is_array($tx) || ! isset($tx['trid'])) {
            throw new InvalidWebhookSignatureException('Webhook do Eupago sem transação.');
        }

        $status = strtolower((string) ($tx['status'] ?? ''));
        $type = match ($status) {
            'paid' => WebhookNotification::SUCCEEDED,
            'error', 'cancel', 'canceled', 'expired' => WebhookNotification::FAILED,
            default => WebhookNotification::IGNORED, // ex.: Refund (o reembolso é tratado à parte)
        };

        $amount = $tx['amount'] ?? null;

        return new WebhookNotification(
            provider: 'eupago',
            eventId: 'eupago-'.$tx['trid'].'-'.($status ?: 'unknown'),
            type: $type,
            reservationId: PaymentCharge::reservationIdFrom(isset($tx['identifier']) ? (string) $tx['identifier'] : null),
            transactionReference: (string) $tx['trid'],
            amount: is_array($amount) ? (isset($amount['value']) ? (float) $amount['value'] : null) : ($amount === null ? null : (float) $amount),
        );
    }

    private function mbway(PaymentCharge $charge): PaymentResult
    {
        [$countryCode, $number] = $this->splitPhone((string) $charge->mbwayPhone);

        $response = $this->send(fn () => $this->http()
            ->withHeaders(['Authorization' => 'ApiKey '.$this->apiKey()])
            ->post('/api/v1.02/mbway/create', [
                'payment' => [
                    'identifier' => $charge->identifier(),
                    'amount' => ['value' => $this->total($charge), 'currency' => 'EUR'],
                    'customerPhone' => $number,
                    'countryCode' => $countryCode,
                    'description' => $charge->description,
                    'lang' => 'PT',
                ],
            ]));

        $data = $response->json() ?? [];

        if ($response->status() === 401) {
            throw new PaymentGatewayException('Eupago: chave da API recusada (EUPAGO_API_KEY).', PaymentGatewayException::NOT_CONFIGURED);
        }

        if (($data['transactionStatus'] ?? null) !== 'Success') {
            return PaymentResult::failed(__('O pedido MB WAY foi recusado. Confirme o número de telemóvel associado ao MB WAY.'));
        }

        $reference = (string) ($data['transactionID'] ?? $data['reference'] ?? '');

        return new PaymentResult(PaymentResult::PENDING, $reference, $reference);
    }

    private function multibanco(PaymentCharge $charge): PaymentResult
    {
        $body = [
            'chave' => $this->apiKey(),
            'valor' => $this->total($charge),
            'id' => $charge->identifier(),
            'per_dup' => 0,
        ];

        if ($charge->referenceExpiresOn !== null) {
            $body['data_fim'] = $charge->referenceExpiresOn->format('Y-m-d');
        }

        $response = $this->send(fn () => $this->http()
            ->withHeaders(['Authorization' => 'ApiKey '.$this->apiKey()])
            ->post('/clientes/rest_api/multibanco/create', $body));

        $data = $response->json() ?? [];

        if ((int) ($data['estado'] ?? -1) === -10) {
            throw new PaymentGatewayException('Eupago: chave da API recusada (EUPAGO_API_KEY).', PaymentGatewayException::NOT_CONFIGURED);
        }

        if (! ($data['sucesso'] ?? false) || blank($data['referencia'] ?? null)) {
            return PaymentResult::failed(__('Não foi possível gerar a referência Multibanco.'));
        }

        $reference = (string) $data['referencia'];

        return new PaymentResult(
            status: PaymentResult::PENDING,
            paymentReference: $reference,
            depositReference: $reference,
            multibanco: [
                'entity' => (string) ($data['entidade'] ?? ''),
                'reference' => trim(chunk_split(preg_replace('/\D/', '', $reference), 3, ' ')),
                'amount' => (float) ($data['valor'] ?? $this->total($charge)),
            ],
        );
    }

    /** Aluguer + caução numa só cobrança. */
    private function total(PaymentCharge $charge): float
    {
        return round($charge->amount + $charge->deposit, 2);
    }

    /**
     * "+351912345678" → ["351", "912345678"] (o Eupago quer o indicativo e o número em separado).
     *
     * @return array{0: string, 1: string}
     */
    private function splitPhone(string $phone): array
    {
        try {
            $number = (new PhoneNumber($phone, 'PT'))->toLibPhoneObject();

            return [(string) $number->getCountryCode(), (string) $number->getNationalNumber()];
        } catch (Throwable) {
            return ['351', preg_replace('/\D/', '', $phone)];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decrypt(string $data, string $iv): array
    {
        $plain = openssl_decrypt(
            (string) base64_decode($data, true),
            'aes-256-cbc',
            (string) $this->webhookSecret,
            OPENSSL_RAW_DATA,
            (string) base64_decode($iv, true),
        );

        $decoded = $plain === false ? null : json_decode($plain, true);

        if (! is_array($decoded)) {
            throw new InvalidWebhookSignatureException('Não foi possível desencriptar o webhook do Eupago.');
        }

        return $decoded;
    }

    /**
     * @param  callable(): Response  $request
     */
    private function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $e) {
            throw new PaymentGatewayException('Eupago sem resposta: '.$e->getMessage(), PaymentGatewayException::UNAVAILABLE, $e);
        }

        if ($response->serverError()) {
            throw new PaymentGatewayException('Eupago respondeu '.$response->status().'.', PaymentGatewayException::UNAVAILABLE);
        }

        return $response;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))->timeout($this->timeout)->acceptJson()->asJson();
    }

    private function apiKey(): string
    {
        if (blank($this->apiKey)) {
            throw new PaymentGatewayException('Falta EUPAGO_API_KEY no .env.', PaymentGatewayException::NOT_CONFIGURED);
        }

        return (string) $this->apiKey;
    }
}
