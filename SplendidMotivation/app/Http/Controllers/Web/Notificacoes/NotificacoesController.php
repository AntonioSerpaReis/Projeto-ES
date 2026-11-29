<?php

namespace App\Http\Controllers\Web\Notificacoes;

use App\Http\Controllers\Controller;
use App\Support\DemoData\NotificacoesDemo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notificações do cliente (ecrã 10) e do staff (ecrã 31). Dados de exemplo até à Fase 6.
 */
class NotificacoesController extends Controller
{
    public function client(): Response
    {
        return Inertia::render('Cliente/Notificacoes', ['notifications' => NotificacoesDemo::client()]);
    }

    public function staff(): Response
    {
        return Inertia::render('Staff/Notificacoes', ['notifications' => NotificacoesDemo::staff()]);
    }
}
