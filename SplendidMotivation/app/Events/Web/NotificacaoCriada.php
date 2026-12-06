<?php

namespace App\Events\Web;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * WebSocket (Reverb): notificação nova no canal privado do utilizador. O React junta-a à lista
 * e atualiza o contador do sino sem recarregar a página.
 */
class NotificacaoCriada implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  array<string, mixed>  $notification  formato do NotificationPresenter (id, type, title, body, when, read...)
     */
    public function __construct(
        public int $userId,
        public array $notification,
        public int $unreadCount,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.'.$this->userId);
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    /** @return array{notification: array<string, mixed>, unread_count: int} */
    public function broadcastWith(): array
    {
        return ['notification' => $this->notification, 'unread_count' => $this->unreadCount];
    }
}
