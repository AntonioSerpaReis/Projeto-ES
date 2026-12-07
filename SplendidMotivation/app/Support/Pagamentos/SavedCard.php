<?php

namespace App\Support\Pagamentos;

/**
 * Cartão guardado no gateway (só o que se pode mostrar: nunca o número completo).
 */
final readonly class SavedCard
{
    public function __construct(
        public string $id,             // pm_...
        public ?string $brand = null,  // visa, mastercard, ...
        public ?string $last4 = null,
        public ?int $expMonth = null,
        public ?int $expYear = null,
    ) {}
}
