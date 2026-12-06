<?php

namespace App\Listeners\Web;

use App\Contracts\EventHandler;
use App\Events\Web\NotificacaoCriada;
use App\Events\Web\ReservaAtualizada;
use App\Services\Notificacoes\NotificacaoService;
use App\Services\Notificacoes\NotificationLinkService;
use App\Services\Reservas\ReservaService;
use App\Services\Utilizadores\ProfileService;
use App\Support\Eventos\DomainEvent;
use App\Support\Notificacoes\NotificationPresenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Web EAPI (diagrama de arquitetura): consumidor da fila `web.tempo-real` do RabbitMQ
 * (`notification.created` e `reservation.*`), que envia ao browser pelo WebSocket (Laravel Reverb),
 * no canal privado de cada utilizador.
 *
 * O WebSocket é um extra: se o Reverb estiver em baixo, fica no log e as páginas mostram os dados
 * ao recarregar (nunca parte o fluxo das reservas nem das notificações).
 */
class EnviarParaWebSocket implements EventHandler
{
    public function __construct(
        private readonly NotificacaoService $notificacoes,
        private readonly ReservaService $reservas,
        private readonly NotificationLinkService $links,
        private readonly ProfileService $perfis,
    ) {}

    public function consume(DomainEvent $event): void
    {
        if ($event->type === 'notification.created') {
            $this->notificationCreated($event);
        } elseif (str_starts_with($event->type, 'reservation.')) {
            $this->reservationChanged($event);
        }
    }

    private function notificationCreated(DomainEvent $event): void
    {
        $notification = ($id = $event->int('notification_id')) === null ? null : $this->notificacoes->find($id);
        if ($notification === null) {
            return;
        }

        // Staff/Admin: com o botão que leva à encomenda (o cliente não o usa).
        $userId = (int) $notification->users_id;
        $list = collect([$notification]);
        $links = in_array($this->perfis->contactFor($userId)['role'] ?? 'user', ['staff', 'admin'], true)
            ? $this->links->forStaff($userId, $list)
            : [];

        $this->send(new NotificacaoCriada(
            $userId,
            NotificationPresenter::forStaff($list, $links)[0],
            $this->notificacoes->unreadCountFor($userId),
        ));
    }

    private function reservationChanged(DomainEvent $event): void
    {
        $reservationId = $event->int('reservation_id');
        $userId = $event->int('user_id');
        if ($reservationId === null || $userId === null) {
            return;
        }

        $status = $this->reservas->statusesByIds([$reservationId])[$reservationId] ?? null;
        if ($status === null) {
            return;
        }

        $this->send(new ReservaAtualizada($userId, $reservationId, $status, $event->type));
    }

    /** Só depois do commit do consumidor; uma falha do Reverb não repete o evento. */
    private function send(object $message): void
    {
        DB::afterCommit(function () use ($message) {
            try {
                event($message); // ShouldBroadcastNow: sai logo pelo Reverb
            } catch (Throwable $e) {
                Log::warning('Não foi possível enviar pelo WebSocket (Reverb).', [
                    'event' => $message::class,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
