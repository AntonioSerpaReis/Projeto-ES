<?php

namespace App\Http\Controllers\Web\Pagamentos;

use App\Http\Controllers\Controller;
use App\Services\Pagamentos\FaturaService;
use App\Services\Pagamentos\PagamentoQueryService;
use App\Services\Reservas\CheckoutService;
use App\Services\Reservas\ReservaService;
use App\Support\Reservas\OrderPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fatura (ecrã 15, Figma 44:1103) de uma reserva paga. "Imprimir" usa a impressão do browser.
 * A base tributável é o aluguer + a entrega; a caução não é faturada, mas aparece no total pago.
 */
class FaturaController extends Controller
{
    public function __construct(
        private readonly ReservaService $reservas,
        private readonly CheckoutService $checkout,
        private readonly FaturaService $faturas,
        private readonly PagamentoQueryService $pagamentos,
        private readonly OrderPresenter $presenter,
    ) {}

    public function __invoke(Request $request, int $reservation): Response
    {
        $order = $this->reservas->find($reservation);

        abort_if($order === null, 404);
        abort_unless((int) $order->user_id === (int) $request->user()->id, 403);

        // Mostra também a fatura anulada (reserva cancelada), com o aviso na página.
        $bill = $this->faturas->latestForReservation($order->id);
        abort_if($bill === null, 404);

        $user = $request->user();
        $summary = $this->checkout->financialSummaryFor($order);
        $deposit = $summary['deposit_amount'];
        $place = trim(implode(' ', array_filter([$user->postal_code, $user->city])));

        return Inertia::render('Cliente/Fatura', [
            'order' => [
                'id' => $order->id,
                'number' => ReservaService::reference($order->id),
                'invoice_number' => $bill->invoice_number,
                'issued_at' => $bill->issued_at->toDateString(),
                'status' => $bill->status,
                'payment_method' => OrderPresenter::paymentMethodLabel($this->pagamentos->paymentMethod($order->id)),
                'customer' => [
                    'name' => $user->billing_name ?: $user->name,
                    'nif' => $user->nif,
                    'address' => implode(', ', array_filter([$user->address, $place])),
                    'email' => $user->email,
                ],
                'items' => $this->presenter->reservationItems($order->items),
                'totals' => [
                    'subtotal' => (float) $bill->subtotal,
                    // a entrega é faturada (entra no subtotal): aparece como linha própria na tabela
                    'delivery_fee' => $summary['delivery_fee'],
                    'vat' => (float) $bill->tax_amount,
                    'tax_rate' => (float) $bill->tax_rate,
                    'deposit' => $deposit,
                    'total' => round((float) $bill->total_amount + $deposit, 2),
                ],
            ],
        ]);
    }
}
