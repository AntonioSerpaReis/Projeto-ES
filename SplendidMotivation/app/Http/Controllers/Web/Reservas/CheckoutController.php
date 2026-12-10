<?php

namespace App\Http\Controllers\Web\Reservas;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\Pagamentos\PagamentoQueryService;
use App\Services\Pagamentos\PagamentoService;
use App\Services\Reservas\CheckoutService;
use App\Services\Reservas\ReservaService;
use App\Support\Reservas\OrderPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Checkout (ecrãs 12 e 12b), Pagamento (13) e Pedido confirmado (14).
 *
 * O checkout guarda os dados no browser; é o botão "Pagar" que cria a reserva (POST /api/v1/checkout,
 * bloqueio de 15 min) e paga (POST /api/v1/checkout/pagamento). Os totais vêm sempre do servidor.
 */
class CheckoutController extends Controller
{
    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly ReservaService $reservas,
        private readonly PagamentoService $pagamentos,
        private readonly OrderPresenter $presenter,
        private readonly PagamentoQueryService $depositos,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        try {
            $cart = $this->checkout->summaries($user);
        } catch (ValidationException) {
            // carrinho vazio ou sem stock: o carrinho mostra o que falta
            return redirect()->route('carrinho');
        }

        $pickup = $this->presenter->totals($cart['summaries']['pickup']);

        return Inertia::render('Cliente/Checkout', [
            'cart' => [
                'items' => $this->presenter->cartItems($cart['items']),
                'totals' => $pickup,
            ],
            'totals_by_method' => [
                'pickup' => $pickup,
                'delivery' => $this->presenter->totals($cart['summaries']['delivery']),
            ],
            'contact' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'nif' => $user->nif,
            ],
            'delivery_fee' => (float) config('pagamentos.checkout.delivery_fee'),
            'pickup_location' => (string) config('reservas.pickup_location'),
            'pickup_days_before' => (int) config('pagamentos.checkout.pickup_days_before'),
        ]);
    }

    /**
     * Pagamento. Sem `reserva`: resumo do carrinho para o método de entrega escolhido (`entrega`).
     * Com `reserva`: a reserva já foi criada (ex.: cartão recusado) e paga-se essa.
     */
    public function payment(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $reservationId = $request->integer('reserva') ?: null;

        if ($reservationId !== null) {
            $reservation = $this->ownedOrFail($request, $reservationId);

            if ($reservation->status !== 'pending') {
                return redirect()->route('checkout.confirmado', ['reserva' => $reservation->id]);
            }

            $items = $this->presenter->reservationItems($reservation->items);
            $totals = $this->presenter->totals($this->checkout->financialSummaryFor($reservation));
            $method = $reservation->delivery_method;
        } else {
            $method = $request->query('entrega') === 'delivery' ? 'delivery' : 'pickup';

            try {
                $cart = $this->checkout->summary($user, $method);
            } catch (ValidationException) {
                return redirect()->route('carrinho');
            }

            $items = $this->presenter->cartItems($cart['items']);
            $totals = $this->presenter->totals($cart['summary']);
        }

        return Inertia::render('Cliente/Pagamento', [
            'cart' => ['items' => $items, 'totals' => $totals],
            'delivery_method' => $method,
            'reservation_id' => $reservationId,
            'stripe_key' => config('pagamentos.stripe.key'),
            'phone' => $user->phone,
        ]);
    }

    public function confirmed(Request $request): Response|RedirectResponse
    {
        $reservationId = $request->integer('reserva');

        if ($reservationId <= 0) {
            return redirect()->route('reservas');
        }

        $reservation = $this->ownedOrFail($request, $reservationId);
        $receipt = $this->pagamentos->receipt($reservation, $request->user());
        $deposit = $this->depositos->depositState($reservation->id);
        $latest = $this->pagamentos->latestAttemptStatus($reservation->id);

        return Inertia::render('Cliente/PedidoConfirmado', [
            'order' => [
                'id' => $reservation->id,
                'number' => $receipt['order_reference'],
                'status' => $reservation->status,
                'status_message' => $receipt['status_message'],
                'start_date' => $receipt['start_date'],
                'end_date' => $receipt['end_date'],
                // "Visa •••• 4242" depois de pago; antes disso (MB WAY/Multibanco por pagar), o meio escolhido.
                'payment_method' => ($paid = $this->depositos->paymentMethodLabel($reservation->id)) !== '—'
                    ? $paid
                    : OrderPresenter::paymentMethodLabel($receipt['payment_method']),
                'deposit' => $deposit['amount'],
                'deposit_label' => self::depositLabel($deposit),
                'total_paid' => $receipt['total_paid'],
                // A página volta a pedir os dados enquanto o MB WAY/Multibanco está por pagar.
                'awaiting_payment' => $reservation->status === 'pending' && $latest === 'pending',
            ],
        ]);
    }

    /**
     * @param  array{state: string, amount: float, method: string|null, authorize_on: string|null}  $deposit
     */
    private static function depositLabel(array $deposit): string
    {
        return match ($deposit['state']) {
            'held' => __('Caução cativada no cartão'),
            'scheduled' => __('Caução a cativar a :date', ['date' => Carbon::parse($deposit['authorize_on'])->format('d/m/Y')]),
            'charged' => __('Caução paga (devolvida no fim)'),
            'returned' => __('Caução devolvida'),
            'failed' => __('Caução por garantir'),
            default => __('Caução'),
        };
    }

    /** 404 se não existir, 403 se for de outro utilizador. */
    private function ownedOrFail(Request $request, int $id): Reservation
    {
        $reservation = $this->reservas->find($id);

        abort_if($reservation === null, 404);
        abort_unless((int) $reservation->user_id === (int) $request->user()->id, 403);

        return $reservation;
    }
}
