<?php

namespace App\Support\Pagamentos;

/**
 * Notificação de um gateway já verificada (assinatura válida), num formato comum ao Stripe e ao Eupago.
 */
final readonly class WebhookNotification
{
    /** Dinheiro recebido (cartão: pagamento do aluguer; Eupago: MB WAY/Multibanco pago). */
    public const SUCCEEDED = 'succeeded';

    /** Caução cativada no cartão (captura manual), à espera do acerto final. */
    public const AUTHORIZED = 'authorized';

    /** Recusado, cancelado ou expirado. */
    public const FAILED = 'failed';

    /** Cativação cancelada no gateway (libertada por nós ou expirada ao fim de ~7 dias). */
    public const CANCELED = 'canceled';

    /** Evento que não interessa (é aceite com 200 para o gateway não repetir). */
    public const IGNORED = 'ignored';

    public function __construct(
        public string $provider,                 // stripe | eupago
        public string $eventId,                  // único por gateway (idempotência)
        public string $type,
        public ?int $reservationId = null,
        public ?string $transactionReference = null,
        public ?float $amount = null,
        public ?string $message = null,
    ) {}
}
