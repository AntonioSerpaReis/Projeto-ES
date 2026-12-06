<?php

namespace App\Services\Pagamentos;

use App\Contracts\PaymentGateway;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Jobs\Pagamentos\ProcessarReembolso;
use App\Models\Payment;
use App\Support\Pagamentos\RefundResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Reembolsos (tabela `payments`, `type = refund`): quando o cliente cancela uma reserva paga ou um
 * pagamento chega depois de a reserva ter sido cancelada.
 *
 * O valor a devolver é o que foi pago (pagamento + caução concluídos) menos o que já foi reembolsado.
 * O reembolso é registado `pending` e processado no gateway por um job (ProcessarReembolso), depois do
 * commit; o job agendado ProcessarReembolsosPendentes volta a tentar os que ficaram pendentes.
 *
 * - Cartão: a caução cativada é libertada (não chega a ser cobrada) e o aluguer é reembolsado no Stripe.
 * - MB WAY / Multibanco: reembolso no Eupago do valor todo (a caução foi cobrada). Sem as credenciais
 *   OAuth do Eupago fica `pending` e faz-se no backoffice.
 */
class ReembolsoService
{
    public function __construct(private readonly PaymentGateway $gateway) {}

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

    /**
     * Pede o reembolso do que foi pago e agenda o processamento no gateway (depois do commit).
     * Devolve null quando não há nada a reembolsar.
     */
    public function refundReservation(int $reservationId): ?Payment
    {
        return $this->refund($reservationId, $this->refundableAmount($reservationId));
    }

    /**
     * Pede o reembolso de `amount` (limitado ao que ainda é reembolsável) e agenda o processamento no
     * gateway. Usado no acerto da caução paga por MB WAY/Multibanco. Null quando não há nada a devolver.
     */
    public function refund(int $reservationId, float $amount): ?Payment
    {
        $amount = round(min($amount, $this->refundableAmount($reservationId)), 2);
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

        $refund = Payment::query()->create([
            'reservations_id' => $reservationId,
            'type' => 'refund',
            'amount' => $amount,
            'status' => 'pending',
            'payment_method' => $method,
            'transaction_reference' => null,
        ]);

        ProcessarReembolso::dispatch($refund->id)->afterCommit();

        return $refund;
    }

    /**
     * Processa um reembolso `pending` no gateway. Idempotente (bloqueia a linha; repetir não devolve
     * duas vezes: a libertação da caução ignora cativações já libertadas e o Stripe usa a chave
     * `refund-{id}`).
     *
     * @return string estado final do reembolso (pending, completed ou failed)
     *
     * @throws PaymentGatewayException gateway indisponível ou sem credenciais (fica `pending`)
     */
    public function process(int $refundId): string
    {
        return DB::transaction(function () use ($refundId) {
            /** @var Payment|null $refund */
            $refund = Payment::query()->whereKey($refundId)->where('type', 'refund')->lockForUpdate()->first();

            if ($refund === null || $refund->status !== 'pending') {
                return $refund?->status ?? 'failed';
            }

            $remaining = (float) $refund->amount;

            // Cartão: a caução cativada liberta-se em vez de se reembolsar (nunca chegou a ser cobrada).
            if ($refund->payment_method === 'credit_card') {
                $holds = Payment::query()
                    ->where('reservations_id', $refund->reservations_id)
                    ->where('type', 'deposit')
                    ->where('payment_method', 'credit_card')
                    ->where('status', 'completed')
                    ->whereNull('captured_at')
                    ->whereNotNull('transaction_reference')
                    ->lockForUpdate()
                    ->get();

                foreach ($holds as $hold) {
                    $this->gateway->releaseDeposit('credit_card', (string) $hold->transaction_reference);
                    $hold->update(['status' => 'refunded']);
                    $remaining = round($remaining - (float) $hold->amount, 2);
                }
            }

            if ($remaining <= 0) {
                $refund->update(['status' => 'completed']);

                return 'completed';
            }

            $payment = Payment::query()
                ->where('reservations_id', $refund->reservations_id)
                ->where('type', 'payment')
                ->where('payment_method', $refund->payment_method)
                ->where('status', 'completed')
                ->whereNotNull('transaction_reference')
                ->latest('id')
                ->first();

            if ($payment === null) {
                Log::warning('Reembolso sem pagamento de origem no gateway: fica para tratar à mão.', ['refund_id' => $refund->id]);

                return 'pending';
            }

            $result = $this->gateway->refund(
                (string) $refund->payment_method,
                (string) $payment->transaction_reference,
                $remaining,
                'refund-'.$refund->id,
            );

            $status = match ($result->status) {
                RefundResult::COMPLETED => 'completed',
                RefundResult::FAILED => 'failed',
                default => 'pending',
            };

            $refund->update(['status' => $status, 'transaction_reference' => $result->reference]);

            if ($status === 'failed') {
                Log::error('Reembolso recusado pelo gateway.', ['refund_id' => $refund->id, 'reason' => $result->message]);
            }

            return $status;
        });
    }
}
