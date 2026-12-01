<?php

namespace App\Contracts;

use App\Exceptions\Pagamentos\InvalidWebhookSignatureException;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\WebhookNotification;

/**
 * Gateway de pagamentos (Stripe para cartão, Eupago para MB WAY e Multibanco), atrás de uma só
 * interface para trocar de fornecedor e fazer mock nos testes. Ligado no AppServiceProvider.
 */
interface PaymentGateway
{
    /**
     * Cobra o aluguer e trata da caução da reserva.
     *
     * @throws PaymentGatewayException gateway indisponível ou mal configurado (não é uma recusa)
     */
    public function charge(PaymentCharge $charge): PaymentResult;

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
