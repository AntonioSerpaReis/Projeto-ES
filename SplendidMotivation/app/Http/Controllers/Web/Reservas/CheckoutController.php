<?php

namespace App\Http\Controllers\Web\Reservas;

use App\Http\Controllers\Controller;
use App\Support\DemoData\ReservasDemo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Checkout (ecrãs 12 e 12b), Pagamento (13) e Pedido confirmado (14).
 * Dados de exemplo até às Fases 4 (reservas) e 5 (Cashier/Stripe).
 */
class CheckoutController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Cliente/Checkout', [
            'cart' => ReservasDemo::cart(),
            'contact' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'nif' => $user->nif,
            ],
            'delivery_fee' => 30.0,
            'assembly_fee' => 40.0,
        ]);
    }

    public function payment(): Response
    {
        return Inertia::render('Cliente/Pagamento', ['cart' => ReservasDemo::cart()]);
    }

    public function confirmed(Request $request): Response
    {
        return Inertia::render('Cliente/PedidoConfirmado', [
            'order' => ReservasDemo::order(),
            'email' => $request->user()->email,
        ]);
    }
}
