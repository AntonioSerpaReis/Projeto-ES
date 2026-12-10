<?php

namespace App\Events\Reservas;

use App\Models\Reservation;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Equipamento levantado no armazém (`reservation.picked_up`): a reserva passou a `in_progress`.
 */
class ReservationPickedUp implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /** @param  int|null  $staffId  quem registou o levantamento */
    public function __construct(public Reservation $reservation, public ?int $staffId = null) {}
}
