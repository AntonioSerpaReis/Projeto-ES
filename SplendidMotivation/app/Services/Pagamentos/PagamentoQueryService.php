<?php

namespace App\Services\Pagamentos;

use App\Models\Payment;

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
}
