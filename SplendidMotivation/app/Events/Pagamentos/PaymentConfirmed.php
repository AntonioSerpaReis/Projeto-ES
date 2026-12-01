<?php

namespace App\Events\Pagamentos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Pagamento do aluguer (e caução) concluído (`payment.confirmed`). A Reservas API consome-o e
 * confirma a reserva (Listeners/Reservas/ConfirmReservationOnPayment).
 * Na Fase 6 passa a ser publicado no RabbitMQ (exchange splendid.events).
 */
class PaymentConfirmed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  array<int, int>  $paymentIds  linhas de `payments` (aluguer e caução)
     */
    public function __construct(
        public int $reservationId,
        public string $paymentMethod,
        public float $amount,
        public array $paymentIds,
    ) {}
}
