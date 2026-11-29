<?php

namespace App\Http\Controllers\Web\Equipamentos;

use App\Http\Controllers\Controller;
use App\Support\DemoData\EquipamentosDemo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Catálogo (ecrã 4, Figma 4:212) e Detalhe do equipamento (ecrã 11, Figma 12:835).
 * Dados de exemplo até existir a API de equipamentos (Fase 2).
 */
class CatalogoController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Publico/Catalogo', [
            'categories' => EquipamentosDemo::categories(),
            'equipment' => EquipamentosDemo::equipment(),
        ]);
    }

    public function show(string $equipment): Response
    {
        $item = EquipamentosDemo::find($equipment);
        abort_if($item === null, 404);

        return Inertia::render('Publico/EquipamentoDetalhe', [
            'equipment' => $item,
            'related' => EquipamentosDemo::related($equipment),
        ]);
    }
}
