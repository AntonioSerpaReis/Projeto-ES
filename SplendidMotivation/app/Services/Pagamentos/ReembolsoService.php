<?php

namespace App\Services\Pagamentos;

use App\Models\Payment;

/**
 * Reembolsos (tabela `payments`, `type = refund`). Chamado quando o cliente cancela uma reserva.
 *
 * O valor a devolver é o que foi pago (pagamento + caução concluídos) menos o que já foi reembolsado.
 * O reembolso fica `pending` até o gateway de pagamentos o processar (Stripe/Cashier, Fase 5).
 */
class ReembolsoService
{
    /** Valor reembolsável de uma reserva (0 se nada foi pago). */
    public function refundableAmount(int $reservationId): float
    {
        $paid = (float) Payment::query()
            ->where('reservations_id', $reservationId)
            ->whereIn('type', ['payment', 'deposit'])
            ->where('status', 'completed')
            ->sum('amount');

        $refunded = (float) Payment::query()
            ->where('reservations_id', $reservationId)
            ->where('type', 'refund')
            ->whereIn('status', ['pending', 'completed'])
            ->sum('amount');

        return max(0.0, round($paid - $refunded, 2));
    }

    /** Pede o reembolso do que foi pago. Devolve null quando não há nada a reembolsar. */
    public function refundReservation(int $reservationId): ?Payment
    {
        $amount = $this->refundableAmount($reservationId);
        if ($amount <= 0) {
            return null;
        }

        // Devolve pelo mesmo meio do último pagamento concluído.
        $method = Payment::query()
            ->where('reservations_id', $reservationId)
            ->whereIn('type', ['payment', 'deposit'])
            ->where('status', 'completed')
            ->latest('id')
            ->value('payment_method');

        return Payment::query()->create([
            'reservations_id' => $reservationId,
            'type' => 'refund',
            'amount' => $amount,
            'status' => 'pending',
            'payment_method' => $method,
            'transaction_reference' => null,
        ]);
    }
}
