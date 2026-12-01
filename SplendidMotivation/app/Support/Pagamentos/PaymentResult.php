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

    /**
     * @param  array{entity: string, reference: string, amount: float}|null  $multibanco
     */
    public function __construct(
        public string $status,
        public ?string $paymentReference = null,
        public ?string $depositReference = null,
        public ?string $failureMessage = null,
        public ?array $multibanco = null,
    ) {}

    public static function failed(string $message, ?string $paymentReference = null): self
    {
        return new self(self::FAILED, $paymentReference, null, $message);
    }
}
