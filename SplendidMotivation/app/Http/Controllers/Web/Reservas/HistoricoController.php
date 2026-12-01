<?php

namespace App\Http\Controllers\Web\Reservas;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Services\Pagamentos\PagamentoQueryService;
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
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $reservations = $this->reservas->listForUser($user, []);
        $metrics = $this->reservas->metricsForUser($user);
        $deposits = $this->pagamentos->depositsByReservation($reservations->pluck('id')->all());

        return Inertia::render('Cliente/Historico', [
            'reservations' => $reservations
                ->map(fn (Reservation $r) => $this->present($r, $deposits[$r->id] ?? null))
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
     * @return array<string, mixed>
     */
    private function present(Reservation $reservation, ?array $deposit): array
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
            'deposit_status' => $this->depositStatus($reservation, $deposit),
            'total' => (float) $reservation->total_amount,
            'items' => $items->map(fn (ReservationItem $i) => [
                'name' => $i->getAttribute('equipment_name') ?? __('Equipamento'),
                'quantity' => (int) $i->quantity,
                // dias cobrados (fim − início); uma reserva de um só dia conta 1
                'days' => max(1, (int) $i->start_date?->diffInDays($i->end_date)),
            ])->values()->all(),
        ];
    }

    /** Textos do mockup: "Retida até à devolução", "Devolvida", "Reembolsada". */
    private function depositStatus(Reservation $reservation, ?array $deposit): string
    {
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
