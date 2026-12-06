<?php

namespace App\Events\Reservas;

use App\Models\Reservation;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Devolução registada (`reservation.completed`). Leva o acerto decidido pelo Staff: a Pagamentos API
 * liberta, captura ou cobra a caução ao consumir o evento (fila `pagamentos.acerto`).
 */
class ReservationCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /**
     * @param  array{devolution_id: int, late_fee: float, damage_fee: float, deposit_retained_amount: float, amount_due: float}  $settlement
     */
    public function __construct(
        public Reservation $reservation,
        public array $settlement,
    ) {}
}
