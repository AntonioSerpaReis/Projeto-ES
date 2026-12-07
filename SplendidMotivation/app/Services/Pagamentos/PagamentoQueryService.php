<?php

namespace App\Services\Pagamentos;

use App\Models\Payment;
use App\Support\Reservas\OrderPresenter;

/**
 * Consultas à tabela `payments` para outros domínios (o histórico de reservas mostra a caução e a
 * fatura mostra o meio de pagamento, sem lerem a tabela diretamente).
 */
class PagamentoQueryService
{
    /**
     * Caução de cada reserva: valor pago e se já foi devolvida/reembolsada.
     *
     * @param  array<int, int>  $reservationIds
     * @return array<int, array{amount: float, returned: bool, refunded: bool}>
     */
    public function depositsByReservation(array $reservationIds): array
    {
        if ($reservationIds === []) {
            return [];
        }

        $payments = Payment::query()
            ->whereIn('reservations_id', array_values(array_unique($reservationIds)))
            ->whereIn('type', ['deposit', 'refund'])
            ->get(['reservations_id', 'type', 'amount', 'status']);

        $result = [];
        foreach ($payments->groupBy('reservations_id') as $reservationId => $rows) {
            $deposits = $rows->where('type', 'deposit')->whereIn('status', ['completed', 'refunded']);

            $result[(int) $reservationId] = [
                'amount' => round((float) $deposits->sum('amount'), 2),
                'returned' => $deposits->contains('status', 'refunded'),
                'refunded' => $rows->where('type', 'refund')->whereIn('status', ['pending', 'completed'])->isNotEmpty(),
            ];
        }

        return $result;
    }

    /**
     * Estado da caução de uma reserva, para o cliente saber o que aconteceu ao dinheiro:
     * - `held`: cativada no cartão (não foi cobrada);
     * - `scheduled`: cartão guardado, cativa-se em `authorize_on` (reserva daqui a mais de uma semana);
     * - `charged`: paga (MB WAY/Multibanco), devolvida depois da devolução do equipamento;
     * - `returned`: libertada ou reembolsada; `failed`: não ficou garantida; `none`: sem caução.
     *
     * @return array{state: string, amount: float, method: string|null, authorize_on: string|null}
     */
    public function depositState(int $reservationId): array
    {
        $row = Payment::query()
            ->where('reservations_id', $reservationId)
            ->where('type', 'deposit')
            ->whereNull('captured_at')
            ->whereIn('status', ['pending', 'completed', 'refunded', 'failed'])
            ->latest('id')
            ->first();

        if ($row === null) {
            return ['state' => 'none', 'amount' => 0.0, 'method' => null, 'authorize_on' => null];
        }

        $state = match (true) {
            $row->status === 'refunded' => 'returned',
            $row->status === 'failed' => 'failed',
            $row->status === 'pending' && $row->authorize_on !== null => 'scheduled',
            $row->status === 'pending' => 'none',
            $row->payment_method === 'credit_card' => 'held',
            default => 'charged',
        };

        return [
            'state' => $state,
            'amount' => round((float) $row->amount, 2),
            'method' => $row->payment_method,
            'authorize_on' => $row->authorize_on?->toDateString(),
        ];
    }

    /** Meio do último pagamento concluído da reserva (mbway, reference, credit_card) ou null. */
    public function paymentMethod(int $reservationId): ?string
    {
        return Payment::query()
            ->where('reservations_id', $reservationId)
            ->whereIn('type', ['payment', 'deposit'])
            ->where('status', 'completed')
            ->latest('id')
            ->value('payment_method');
    }

    /** Meio do último pagamento concluído como aparece no ecrã: "Visa •••• 4242", "MB WAY", … ou "—". */
    public function paymentMethodLabel(int $reservationId): string
    {
        $row = Payment::query()
            ->where('reservations_id', $reservationId)
            ->whereIn('type', ['payment', 'deposit'])
            ->where('status', 'completed')
            ->latest('id')
            ->first(['payment_method', 'card_brand', 'card_last4']);

        return OrderPresenter::paymentMethodLabel($row?->payment_method, $row?->card_brand, $row?->card_last4);
    }
}
