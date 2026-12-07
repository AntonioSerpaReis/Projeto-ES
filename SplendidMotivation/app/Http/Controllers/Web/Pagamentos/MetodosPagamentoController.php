<?php

namespace App\Http\Controllers\Web\Pagamentos;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Métodos de pagamento do cliente (sem frame no Figma; segue o Perfil, 9:754). Os cartões vêm da API
 * (/api/v1/pagamentos/cartoes) depois de a página abrir: se o Stripe falhar, a página mostra um aviso.
 */
class MetodosPagamentoController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Cliente/MetodosPagamento');
    }
}
