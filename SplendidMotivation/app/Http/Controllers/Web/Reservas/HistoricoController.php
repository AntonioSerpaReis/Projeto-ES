<?php

namespace App\Http\Controllers\Web\Reservas;

use App\Http\Controllers\Controller;
use App\Support\DemoData\ReservasDemo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Histórico de reservas (ecrã 7, com o modal Cancelar reserva, ecrã 17). Dados de exemplo até à Fase 4.
 */
class HistoricoController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Cliente/Historico', [
            'reservations' => ReservasDemo::history(),
            'stats' => ReservasDemo::historyStats(),
        ]);
    }
}
