<?php

namespace App\Services\Pagamentos;

use App\Services\Reservas\CheckoutService;
use App\Services\Reservas\ReservaService;
use App\Support\Reservas\OrderPresenter;

/**
 * Comprovativo de pagamento de uma reserva (email enviado ao cliente quando o pagamento é confirmado):
 * os mesmos números da página Fatura (ecrã 15). A base tributável é o aluguer + a entrega; a caução
 * não é faturada, mas entra no total pago.
 */
class ComprovativoService
{
    public function __construct(
        private readonly ReservaService $reservas,
        private readonly CheckoutService $checkout,
        private readonly FaturaService $faturas,
        private readonly PagamentoQueryService $pagamentos,
        private readonly OrderPresenter $presenter,
    ) {}

    /**
     * Null se a reserva não existir ou ainda não tiver fatura em vigor.
     *
     * @return array{reservation_id: int, reference: string, invoice_number: string, issued_at: string, payment_method: string, items: array<int, array<string, mixed>>, totals: array{subtotal: float, delivery_fee: float, vat: float, tax_rate: float, deposit: float, total: float}}|null
     */
    public function forReservation(int $reservationId): ?array
    {
        $reservation = $this->reservas->find($reservationId);
        $bill = $reservation === null ? null : $this->faturas->findForReservation($reservationId);

        if ($reservation === null || $bill === null) {
            return null;
        }

        $summary = $this->checkout->financialSummaryFor($reservation);

        return [
            'reservation_id' => $reservation->id,
            'reference' => ReservaService::reference($reservation->id),
            'invoice_number' => (string) $bill->invoice_number,
            'issued_at' => $bill->issued_at->copy()->setTimezone((string) config('app.display_timezone'))->format('d/m/Y H:i'),
            'payment_method' => OrderPresenter::paymentMethodLabel($this->pagamentos->paymentMethod($reservation->id)),
            'items' => $this->presenter->reservationItems($reservation->items),
            'totals' => [
                'subtotal' => (float) $bill->subtotal,
                'delivery_fee' => $summary['delivery_fee'],
                'vat' => (float) $bill->tax_amount,
                'tax_rate' => (float) $bill->tax_rate,
                'deposit' => $summary['deposit_amount'],
                'total' => round((float) $bill->total_amount + $summary['deposit_amount'], 2),
            ],
        ];
    }
}
