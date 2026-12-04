<?php

namespace App\Http\Controllers\Web\Orcamento;

use App\Http\Controllers\Controller;
use App\Services\Orcamento\AssistenteOrcamentoService;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Assistente de orçamento com IA (ecrã 28, Figma 54:1671). A conversa passa pela API
 * /api/v1/assistente-ia (o LLM só é chamado no servidor).
 */
class OrcamentoController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Cliente/Orcamento', [
            'greeting' => AssistenteOrcamentoService::GREETING,
            // atalhos por baixo da conversa (textos do mockup)
            'suggestions' => ['Adicionar iluminação de palco', 'Reduzir orçamento', 'Incluir entrega e montagem'],
            'tax_rate' => (float) config('pagamentos.checkout.tax_rate'),
        ]);
    }
}
