<?php

namespace App\Http\Controllers\Web\Reservas;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Services\Logistica\StaffActivityQueryService;
use App\Services\Pagamentos\FaturaService;
use App\Services\Pagamentos\PagamentoQueryService;
use App\Services\Reservas\CheckoutService;
use App\Services\Reservas\ReservaService;
use App\Services\Utilizadores\ProfileService;
use App\Support\Reservas\OrderPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff · Reserva (/ops/reservas/{reservation}): para onde levam as notificações do Staff/Admin
 * ("Nova reserva", "Devolução a vencer"...). Só leitura: estado, datas, equipamentos, valores e as
 * paragens de entrega/recolha com quem as faz. Não existe frame no Figma: usa os componentes das
 * outras páginas do Staff. RGPD: a morada só aparece a quem tem a paragem atribuída.
 */
class ReservaStaffController extends Controller
{
    public function __construct(
        private readonly ReservaService $reservas,
        private readonly CheckoutService $checkout,
        private readonly FaturaService $faturas,
        private readonly PagamentoQueryService $pagamentos,
        private readonly StaffActivityQueryService $logistica,
        private readonly ProfileService $perfis,
        private readonly OrderPresenter $presenter,
    ) {}

    public function __invoke(Request $request, int $reservation): Response
    {
        $order = $this->reservas->find($reservation);
        abort_if($order === null, 404);

        $me = (int) $request->user()->id;
        $stops = $this->logistica->stopsForReservation($order->id);
        $names = $this->perfis->namesFor([(int) $order->user_id, ...array_column($stops, 'staff_id')]);
        $summary = $this->checkout->financialSummaryFor($order);
        $bill = $this->faturas->latestForReservation($order->id);
        $items = $this->presenter->reservationItems($order->items);

        return Inertia::render('Staff/Reserva', [
            'reservation' => [
                'id' => $order->id,
                'number' => ReservaService::reference($order->id),
                'status' => $order->status,
                'customer' => $names[(int) $order->user_id] ?? '—',
                'start_date' => collect($items)->min('start_date'),
                'end_date' => collect($items)->max('end_date'),
                'payment_method' => OrderPresenter::paymentMethodLabel($this->pagamentos->paymentMethod($order->id)),
                'invoice_number' => $bill?->invoice_number,
                'items' => $items,
                'totals' => [
                    'subtotal' => $summary['subtotal'],
                    'delivery_fee' => $summary['delivery_fee'],
                    'vat' => $summary['vat_amount'],
                    'deposit' => $summary['deposit_amount'],
                    'total' => (float) $order->total_amount,
                ],
                'stops' => array_map(fn (array $s) => [
                    'id' => $s['id'],
                    'type' => $s['type'] === Delivery::TYPE_COLLECTION ? 'Recolha' : 'Entrega',
                    'when' => $this->dateTime($s['scheduled_at']),
                    'staff' => $s['staff_id'] === null ? null : ($names[$s['staff_id']] ?? '—'),
                    'mine' => $s['staff_id'] === $me,
                    'done' => $s['done'],
                    'done_at' => $this->dateTime($s['completed_at']),
                    // RGPD: morada só para o colaborador atribuído; os outros veem a localidade.
                    'address' => $s['staff_id'] === $me
                        ? trim(implode(', ', array_filter([$s['address'], trim(($s['postal_code'] ?? '').' '.($s['city'] ?? ''))])))
                        : null,
                    'city' => $s['city'],
                ], $stops),
                'pickup' => $stops === [],
            ],
        ]);
    }

    private function dateTime(?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone((string) config('app.display_timezone'))->locale('pt_PT')->translatedFormat('j M, H:i');
    }
}
