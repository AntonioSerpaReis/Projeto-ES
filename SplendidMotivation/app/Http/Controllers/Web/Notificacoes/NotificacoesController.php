<?php

namespace App\Http\Controllers\Web\Notificacoes;

use App\Http\Controllers\Controller;
use App\Services\Notificacoes\NotificacaoService;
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
    public function __construct(private readonly NotificacaoService $notificacoes) {}

    public function client(Request $request): Response
    {
        return Inertia::render('Cliente/Notificacoes', [
            'notifications' => NotificationPresenter::forClient(
                $this->notificacoes->listFor($request->user(), limit: NotificacaoService::PAGE_LIMIT)
            ),
        ]);
    }

    public function staff(Request $request): Response
    {
        return Inertia::render('Staff/Notificacoes', [
            'notifications' => NotificationPresenter::forStaff(
                $this->notificacoes->listFor($request->user(), limit: NotificacaoService::PAGE_LIMIT)
            ),
        ]);
    }
}
