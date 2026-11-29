<?php

namespace App\Http\Controllers\Web\Pagamentos;

use App\Http\Controllers\Controller;
use App\Support\DemoData\ReservasDemo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fatura (ecrã 15, Figma 44:1103). Dados de exemplo até à Fase 5 (faturas PDF).
 */
class FaturaController extends Controller
{
    public function __invoke(int $reservation): Response
    {
        $order = ReservasDemo::order();
        abort_unless(in_array($reservation, array_column(ReservasDemo::history(), 'id'), true), 404);

        return Inertia::render('Cliente/Fatura', ['order' => ['id' => $reservation] + $order]);
    }
}
