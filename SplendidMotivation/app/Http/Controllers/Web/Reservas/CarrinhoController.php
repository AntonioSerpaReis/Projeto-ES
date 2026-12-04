<?php

namespace App\Http\Controllers\Web\Reservas;

use App\Http\Controllers\Controller;
use App\Services\Reservas\CarrinhoService;
use App\Support\Reservas\OrderPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Carrinho (ecrã 5, Figma 4:466). Os dados iniciais vêm do CarrinhoService; alterar a quantidade
 * e remover passam pela API (/api/v1/carrinho) e a página volta a pedir estes props.
 */
class CarrinhoController extends Controller
{
    public function __construct(
        private readonly CarrinhoService $carrinho,
        private readonly OrderPresenter $presenter,
    ) {}

    public function __invoke(Request $request): Response
    {
        $items = $this->carrinho->items($request->user());
        $summary = CarrinhoService::financialSummary(CarrinhoService::linesFromCart($items));

        return Inertia::render('Cliente/Carrinho', [
            'cart' => [
                'items' => $this->presenter->cartItems($items),
                'totals' => $this->presenter->totals($summary),
            ],
            // [cart_item_id => mensagem] para as linhas que deixaram de ter stock
            'unavailable' => (object) $this->carrinho->unavailableItems($items),
        ]);
    }
}
