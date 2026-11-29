<?php

namespace App\Http\Controllers\Web\Orcamento;

use App\Http\Controllers\Controller;
use App\Support\DemoData\OrcamentoDemo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assistente de orçamento com IA (ecrã 28, Figma 54:1671). Conversa de exemplo até à Fase 8.
 */
class OrcamentoController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Cliente/Orcamento', [
            'conversation' => OrcamentoDemo::conversation(),
            'proposal' => OrcamentoDemo::proposal(),
        ]);
    }
}
