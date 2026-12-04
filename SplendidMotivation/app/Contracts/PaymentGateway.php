<?php

namespace App\Contracts;

use App\Exceptions\Pagamentos\InvalidWebhookSignatureException;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\RefundResult;
use App\Support\Pagamentos\SavedCardCharge;
use App\Support\Pagamentos\WebhookNotification;

/**
 * Gateway de pagamentos (Stripe para cartão, Eupago para MB WAY e Multibanco), atrás de uma só
 * interface para trocar de fornecedor e fazer mock nos testes. Ligado no AppServiceProvider.
 *
 * Todos os métodos que falam com o gateway lançam PaymentGatewayException quando ele não responde
 * ou não está configurado (não é uma recusa: pode tentar-se de novo mais tarde).
 */
interface PaymentGateway
{
    /**
     * Cobra o aluguer e trata da caução da reserva.
     *
     * @throws PaymentGatewayException
     */
    public function charge(PaymentCharge $charge): PaymentResult;

    /**
     * Cativa (ou cobra, com `capture`) no cartão guardado, sem o cliente presente. Só cartão.
     *
     * @throws PaymentGatewayException
     */
    public function chargeSavedCard(SavedCardCharge $charge): PaymentResult;

    /**
     * Liberta uma caução cativada. Idempotente: uma cativação já libertada ou expirada não dá erro.
     *
     * @throws PaymentGatewayException
     */
    public function releaseDeposit(string $method, string $reference): void;

    /**
     * Captura parte (ou toda) a caução cativada; o resto é libertado.
     *
     * @throws PaymentGatewayException
     */
    public function captureDeposit(string $method, string $reference, float $amount): void;

    /**
     * Devolve `amount` de um pagamento concluído.
     *
     * @throws PaymentGatewayException
     */
    public function refund(string $method, string $reference, float $amount, string $idempotencyKey): RefundResult;

    /**
     * Verifica a assinatura de um webhook e devolve-o num formato comum.
     *
     * @param  array<string, string|null>  $headers  cabeçalhos em minúsculas
     *
     * @throws InvalidWebhookSignatureException assinatura em falta ou inválida
     * @throws PaymentGatewayException segredo do webhook não configurado
     */
    public function parseWebhook(string $provider, string $payload, array $headers): WebhookNotification;
}
