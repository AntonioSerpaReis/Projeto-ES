<?php

namespace App\Http\Controllers\Web\Equipamentos;

use App\Http\Controllers\Controller;
use App\Support\DemoData\AdminDemo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin · Inventário (ecrã 19) e Manutenção (ecrã 22). Dados de exemplo até à Fase 2.
 */
class InventarioController extends Controller
{
    public function inventario(): Response
    {
        return Inertia::render('Admin/Inventario', AdminDemo::inventory());
    }

    public function manutencao(): Response
    {
        return Inertia::render('Admin/Manutencao', AdminDemo::maintenance());
    }
}
