<?php

namespace App\Support\Pagamentos;

/**
 * Resposta do gateway a um reembolso.
 *
 * - completed: devolvido (ou aceite pelo gateway, que trata do resto);
 * - pending: o gateway aceitou mas ainda está a processar (ex.: Multibanco por transferência);
 * - failed: recusado (ex.: pagamento já reembolsado ou valor acima do pago).
 */
final readonly class RefundResult
{
    public const COMPLETED = 'completed';

    public const PENDING = 'pending';

    public const FAILED = 'failed';

    public function __construct(
        public string $status,
        public ?string $reference = null,
        public ?string $message = null,
    ) {}
}
