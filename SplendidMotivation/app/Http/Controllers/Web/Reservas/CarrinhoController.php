<?php

namespace App\Http\Controllers\Web\Reservas;

use App\Http\Controllers\Controller;
use App\Support\DemoData\ReservasDemo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Carrinho (ecrã 5, Figma 4:466). Dados de exemplo até à Fase 4.
 */
class CarrinhoController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Cliente/Carrinho', ['cart' => ReservasDemo::cart()]);
    }
}
