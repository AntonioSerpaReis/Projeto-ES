<?php

namespace App\Http\Controllers\Web\Logistica;

use App\Http\Controllers\Controller;
use App\Support\DemoData\LogisticaDemo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Área do Staff (/ops): levantamentos, devoluções e entregas (ecrãs 25, 26, 27, 29, 30).
 * Dados de exemplo até à Fase 7 (Services de Logística + OpenRouteService).
 */
class OperacoesController extends Controller
{
    public function levantamentos(): Response
    {
        return Inertia::render('Staff/Levantamentos', LogisticaDemo::today());
    }

    public function levantamento(int $reservation): Response
    {
        abort_unless($this->knownId('pickups', $reservation), 404);

        return Inertia::render('Staff/RegistarLevantamento', ['pickup' => LogisticaDemo::pickup($reservation)]);
    }

    public function devolucao(int $rental): Response
    {
        abort_unless($this->knownId('returns', $rental), 404);

        return Inertia::render('Staff/RegistarDevolucao', ['devolution' => LogisticaDemo::devolution($rental)]);
    }

    public function entregas(): Response
    {
        return Inertia::render('Staff/Entregas', LogisticaDemo::deliveries());
    }

    public function entrega(int $delivery): Response
    {
        abort_unless(in_array($delivery, array_column(LogisticaDemo::deliveries()['stops'], 'id'), true), 404);

        return Inertia::render('Staff/EntregaEmCurso', ['delivery' => LogisticaDemo::delivery($delivery)]);
    }

    private function knownId(string $list, int $id): bool
    {
        return in_array($id, array_column(LogisticaDemo::today()[$list], 'id'), true);
    }
}
