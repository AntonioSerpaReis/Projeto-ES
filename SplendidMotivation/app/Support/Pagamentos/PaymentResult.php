<?php

namespace App\Support\Pagamentos;

/**
 * Resposta do gateway a uma cobrança.
 *
 * - completed: aluguer cobrado e caução cativada (cartão);
 * - pending: à espera do cliente (aceitar o MB WAY na app, pagar a referência Multibanco) — a
 *   confirmação chega por webhook;
 * - failed: recusado pelo gateway (API: 402).
 */
final readonly class PaymentResult
{
    public const COMPLETED = 'completed';

    public const PENDING = 'pending';

    public const FAILED = 'failed';

    /** Caução no cartão adiada: o cartão fica guardado e a cativação é feita perto da data. */
    public const DEFERRED = 'deferred';

    /**
     * @param  array{entity: string, reference: string, amount: float}|null  $multibanco
     * @param  string|null  $depositStatus  estado da caução quando difere do pagamento (cartão: deferred)
     * @param  string|null  $cardBrand  marca do cartão (visa, mastercard, …), sem dados sensíveis
     * @param  string|null  $cardLast4  últimos 4 dígitos do cartão
     */
    public function __construct(
        public string $status,
        public ?string $paymentReference = null,
        public ?string $depositReference = null,
        public ?string $failureMessage = null,
        public ?array $multibanco = null,
        public ?string $depositStatus = null,
        public ?string $gatewayCustomerId = null,
        public ?string $paymentMethodId = null,
        public ?string $cardBrand = null,
        public ?string $cardLast4 = null,
    ) {}

    public static function failed(string $message, ?string $paymentReference = null): self
    {
        return new self(self::FAILED, $paymentReference, null, $message);
    }
}
