<?php

namespace App\Http\Controllers\Web\Relatorios;

use App\Http\Controllers\Controller;
use App\Support\DemoData\AdminDemo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin · Dashboard (ecrã 6) e Relatórios financeiros (ecrã 23). Dados de exemplo até à Fase 9.
 */
class RelatoriosController extends Controller
{
    public function dashboard(): Response
    {
        return Inertia::render('Admin/Dashboard', AdminDemo::dashboard());
    }

    public function financeiros(): Response
    {
        return Inertia::render('Admin/Relatorios', AdminDemo::reports());
    }
}
