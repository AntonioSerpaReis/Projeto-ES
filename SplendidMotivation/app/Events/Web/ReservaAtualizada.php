<?php

namespace App\Events\Web;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * WebSocket (Reverb): a reserva do cliente mudou (`reservation.*`). As páginas que a mostram
 * (Pedido Confirmado, Histórico) voltam a pedir os dados ao servidor.
 */
class ReservaAtualizada implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $userId,
        public int $reservationId,
        public string $status,
        public string $event,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.'.$this->userId);
    }

    public function broadcastAs(): string
    {
        return 'reservation.updated';
    }

    /** @return array{reservation_id: int, status: string, event: string} */
    public function broadcastWith(): array
    {
        return ['reservation_id' => $this->reservationId, 'status' => $this->status, 'event' => $this->event];
    }
}
