<?php

namespace App\Support\Pagamentos;

/**
 * Cobrança ou cativação no cartão guardado do cliente, sem o cliente presente (off-session):
 * cativar a caução perto da data, renovar a cativação ou cobrar danos acima da caução.
 */
final readonly class SavedCardCharge
{
    public function __construct(
        public int $reservationId,
        public string $description,
        public float $amount,
        public string $customerId,       // cus_...
        public string $paymentMethodId,  // pm_...
        public string $idempotencyKey,
        public bool $capture = false,    // false = só cativar (caução); true = cobrar já
        public string $type = 'deposit', // metadata no gateway (deposit | damages)
    ) {}
}
