<?php

namespace App\Http\Controllers\Web\Reservas;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Services\Pagamentos\AcertoCaucaoService;
use App\Services\Pagamentos\FaturaService;
use App\Services\Pagamentos\PagamentoQueryService;
use App\Services\Reservas\CarrinhoService;
use App\Services\Reservas\ReservaService;
use App\Services\Reservas\ReservationQueryService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Histórico de reservas (ecrã 7, com o modal Cancelar reserva, ecrã 17).
 * Lê as reservas reais do cliente; o cancelamento vai pela API POST /api/v1/reservas/{id}/cancelar.
 */
class HistoricoController extends Controller
{
    public function __construct(
        private readonly ReservaService $reservas,
        private readonly PagamentoQueryService $pagamentos,
        private readonly AcertoCaucaoService $acertos,
        private readonly FaturaService $faturas,
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $reservations = $this->reservas->listForUser($user, []);
        $metrics = $this->reservas->metricsForUser($user);
        $deposits = $this->pagamentos->depositsByReservation($reservations->pluck('id')->all());
        $settlements = $this->acertos->summariesByReservation($reservations->pluck('id')->all());
        $invoiced = array_flip($this->faturas->reservationIdsWithInvoice($reservations->pluck('id')->all()));

        return Inertia::render('Cliente/Historico', [
            'reservations' => $reservations
                ->map(fn (Reservation $r) => [
                    ...$this->present($r, $deposits[$r->id] ?? null, $settlements[$r->id] ?? null),
                    // Só há fatura depois do pagamento: sem ela o botão "Descarregar fatura" não aparece.
                    'has_invoice' => isset($invoiced[$r->id]),
                ])
                ->values()
                ->all(),
            'stats' => [
                'total' => $metrics['total_reservations'],
                'active' => $reservations->whereIn('status', ReservationQueryService::ACTIVE_STATUSES)->count(),
                'completed' => $reservations->where('status', 'completed')->count(),
                'cancelled' => $reservations->where('status', 'cancelled')->count(),
                'invested' => $metrics['total_invested'],
            ],
        ]);
    }

    /**
     * Formato que a página Cliente/Historico espera.
     *
     * @param  array{amount: float, returned: bool, refunded: bool}|null  $deposit
     * @param  array{status: string, outstanding: float, paid: bool}|null  $settlement  acerto da caução (Pagamentos)
     * @return array<string, mixed>
     */
    private function present(Reservation $reservation, ?array $deposit, ?array $settlement = null): array
    {
        $items = $reservation->items;

        return [
            'id' => $reservation->id,
            'number' => ReservaService::reference($reservation->id),
            'placed_at' => $reservation->created_at?->toDateString(),
            'status' => $reservation->status,
            'start_date' => $items->min(fn (ReservationItem $i) => $i->start_date?->toDateString()),
            'end_date' => $items->max(fn (ReservationItem $i) => $i->end_date?->toDateString()),
            'deposit' => $deposit['amount'] ?? 0.0,
            'deposit_status' => $this->depositStatus($reservation, $deposit, $settlement),
            // Acerto da caução depois da devolução: link "Ver acerto" (ou "Pagar valor em dívida").
            'settlement' => $settlement === null ? null : [
                'status' => $settlement['status'],
                'debt' => $settlement['status'] === 'settled' && $settlement['outstanding'] > 0 && ! $settlement['paid'],
            ],
            'total' => (float) $reservation->total_amount,
            'items' => $items->map(fn (ReservationItem $i) => [
                'name' => $i->getAttribute('equipment_name') ?? __('Equipamento'),
                'quantity' => (int) $i->quantity,
                // dias cobrados (fim − início); uma reserva de um só dia conta 1
                'days' => CarrinhoService::rentalDays($i->start_date, $i->end_date),
            ])->values()->all(),
        ];
    }

    /**
     * Textos do mockup: "Retida até à devolução", "Devolvida", "Reembolsada"; e, durante o acerto depois da
     * devolução, "Em acerto" ou "Valor em dívida".
     *
     * @param  array{status: string, outstanding: float, paid: bool}|null  $settlement
     */
    private function depositStatus(Reservation $reservation, ?array $deposit, ?array $settlement = null): string
    {
        if ($settlement !== null && $settlement['status'] !== 'settled') {
            return __('Em acerto');
        }

        if ($settlement !== null && $settlement['outstanding'] > 0 && ! $settlement['paid']) {
            return __('Valor em dívida');
        }

        if ($deposit === null || $deposit['amount'] <= 0) {
            return __('Sem caução');
        }

        if ($reservation->status === 'cancelled' || $deposit['refunded']) {
            return __('Reembolsada');
        }

        if ($reservation->status === 'completed' || $deposit['returned']) {
            return __('Devolvida');
        }

        return __('Retida até à devolução');
    }
}
