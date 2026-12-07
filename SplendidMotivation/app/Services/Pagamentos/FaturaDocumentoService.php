<?php

namespace App\Services\Pagamentos;

use App\Models\Reservation;
use App\Models\User;
use App\Services\Reservas\CheckoutService;
use App\Services\Reservas\ReservaService;
use App\Support\Reservas\OrderPresenter;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Conteúdo da fatura de uma reserva (página Fatura, ecrã 15, e PDF). A base tributável é o aluguer + a
 * entrega; a caução não é faturada, mas aparece no total pago. Inclui a fatura anulada (reserva cancelada).
 */
class FaturaDocumentoService
{
    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly FaturaService $faturas,
        private readonly PagamentoQueryService $pagamentos,
        private readonly OrderPresenter $presenter,
    ) {}

    /** @return array<string, mixed>|null null se a reserva ainda não tem fatura */
    public function build(Reservation $order, User $user): ?array
    {
        $bill = $this->faturas->latestForReservation($order->id);
        if ($bill === null) {
            return null;
        }

        $summary = $this->checkout->financialSummaryFor($order);
        $deposit = $summary['deposit_amount'];
        $place = trim(implode(' ', array_filter([$user->postal_code, $user->city])));

        return [
            'id' => $order->id,
            'number' => ReservaService::reference($order->id),
            'invoice_number' => $bill->invoice_number,
            'issued_at' => $bill->issued_at->toDateString(),
            'status' => $bill->status,
            'payment_method' => $this->pagamentos->paymentMethodLabel($order->id),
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
        ];
    }

    /**
     * PDF (A4) da fatura, gerado na hora a partir de resources/views/pdf/fatura.blade.php.
     *
     * @param  array<string, mixed>  $document  build()
     */
    public function pdf(array $document): string
    {
        return Pdf::loadView('pdf.fatura', ['f' => $document])->setPaper('a4')->output();
    }

    /** "FT 2026/000418" → fatura_FT-2026-000418.pdf */
    public static function filename(array $document): string
    {
        return 'fatura_'.trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) $document['invoice_number']), '-').'.pdf';
    }
}
