<?php

namespace App\Contracts;

use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Support\Pagamentos\SavedCard;

/**
 * Cartões guardados no cliente do gateway (hoje o Stripe). Separado do PaymentGateway porque só o
 * cartão se guarda (MB WAY e Multibanco não). Ligado no AppServiceProvider; mock nos testes.
 */
interface SavedCards
{
    /**
     * Cartões do cliente do gateway.
     *
     * @return list<SavedCard>
     *
     * @throws PaymentGatewayException
     */
    public function list(string $customerId): array;

    /**
     * Desassocia o cartão do cliente (deixa de se poder cobrar sem o cliente presente).
     *
     * @throws PaymentGatewayException
     */
    public function detach(string $paymentMethodId): void;
}
