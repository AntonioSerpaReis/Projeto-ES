<?php

namespace App\Support\Pagamentos;

use Carbon\CarbonInterface;

/**
 * Pedido de cobrança enviado ao gateway: o aluguer e a caução de uma reserva.
 * Nunca leva dados do cartão: só o token gerado pelo gateway no browser (PCI-DSS).
 */
final readonly class PaymentCharge
{
    public function __construct(
        public string $method,              // credit_card | mbway | reference
        public int $reservationId,
        public string $description,         // "Reserva #0418"
        public float $amount,               // aluguer (com IVA e entrega), sem caução
        public float $deposit,              // caução (cativada no cartão; cobrada junto nos outros meios)
        public string $idempotencyKey,      // evita cobrar duas vezes se o pedido for repetido
        public ?string $customerEmail = null,
        public ?int $customerId = null,
        public ?string $cardToken = null,   // tok_... ou pm_... (Stripe.js)
        public ?string $mbwayPhone = null,  // E.164 (+351912345678)
        public ?CarbonInterface $referenceExpiresOn = null, // prazo da referência Multibanco
        public ?string $gatewayCustomerId = null,           // cliente já existente no gateway (cus_...)
        public bool $deferDeposit = false,                   // cartão: guardar o cartão e cativar a caução mais tarde
    ) {}

    /** Identificador da reserva no gateway (volta nos webhooks). */
    public function identifier(): string
    {
        return self::identifierFor($this->reservationId);
    }

    public static function identifierFor(int $reservationId): string
    {
        return 'RES-'.$reservationId;
    }

    /** Id da reserva a partir do identificador do gateway ("RES-418" → 418), ou null. */
    public static function reservationIdFrom(?string $identifier): ?int
    {
        return $identifier !== null && preg_match('/^RES-(\d+)$/', $identifier, $m) ? (int) $m[1] : null;
    }
}
