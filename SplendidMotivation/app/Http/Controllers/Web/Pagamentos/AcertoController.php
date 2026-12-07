<?php

namespace App\Http\Controllers\Web\Pagamentos;

use App\Http\Controllers\Controller;
use App\Services\Pagamentos\AcertoCaucaoService;
use App\Support\Pagamentos\SettlementPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Acerto da caução de uma reserva devolvida (sem frame no Figma; segue a Fatura, 44:1103): detalhe com as
 * fotografias das avarias, contestar no prazo e pagar o que ficou em dívida. As ações vão pela API
 * (/api/v1/acertos/{id}/...).
 */
class AcertoController extends Controller
{
    public function __construct(
        private readonly AcertoCaucaoService $acertos,
        private readonly SettlementPresenter $presenter,
    ) {}

    public function __invoke(Request $request, int $reservation): Response
    {
        $settlement = $this->acertos->forReservation($reservation);

        abort_if($settlement === null, 404);
        abort_unless((int) $settlement->user_id === (int) $request->user()->id, 403);

        return Inertia::render('Cliente/Acerto', [
            'settlement' => $this->presenter->present($settlement),
            'stripe_key' => config('pagamentos.stripe.key'),
            'phone' => $request->user()->phone,
        ]);
    }
}
