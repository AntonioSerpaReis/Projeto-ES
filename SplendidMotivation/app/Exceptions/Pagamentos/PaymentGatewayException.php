<?php

namespace App\Exceptions\Pagamentos;

use RuntimeException;
use Throwable;

/**
 * O gateway de pagamentos não respondeu ou está mal configurado (API: 503). Não é uma recusa do
 * pagamento (essa devolve 402): o cliente pode tentar de novo mais tarde.
 */
class PaymentGatewayException extends RuntimeException
{
    /** Falta a chave no .env (STRIPE_SECRET, EUPAGO_API_KEY, segredos dos webhooks). */
    public const NOT_CONFIGURED = 'not_configured';

    /** Gateway em baixo, sem rede ou erro inesperado. */
    public const UNAVAILABLE = 'unavailable';

    public function __construct(
        string $message,
        public readonly string $reason = self::UNAVAILABLE,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
