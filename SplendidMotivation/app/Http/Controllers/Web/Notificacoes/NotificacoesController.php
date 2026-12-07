<?php

namespace App\Http\Controllers\Web\Notificacoes;

use App\Http\Controllers\Controller;
use App\Services\Notificacoes\NotificacaoService;
use App\Services\Notificacoes\NotificationLinkService;
use App\Support\Notificacoes\NotificationPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notificações do cliente (ecrã 10) e do Staff (ecrã 31). Marcar como lida passa pela API
 * (/api/v1/notificacoes/...).
 */
class NotificacoesController extends Controller
{
    public function __construct(
        private readonly NotificacaoService $notificacoes,
        private readonly NotificationLinkService $links,
    ) {}

    public function client(Request $request): Response
    {
        return Inertia::render('Cliente/Notificacoes', [
            'notifications' => NotificationPresenter::forClient(
                $notifications = $this->notificacoes->listFor($request->user()),
                $this->links->forClient($notifications),
            ),
        ]);
    }

    public function staff(Request $request): Response
    {
        $notifications = $this->notificacoes->listFor($request->user());

        return Inertia::render('Staff/Notificacoes', [
            'notifications' => NotificationPresenter::forStaff(
                $notifications,
                $this->links->forStaff((int) $request->user()->id, $notifications, $request->user()->role === 'admin'),
            ),
        ]);
    }
}
