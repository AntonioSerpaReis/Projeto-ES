<?php

namespace App\Services\Pagamentos;

use App\Events\Pagamentos\DepositSettled;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * Acerto final da caução depois da devolução (diagrama Processar Acerto). `amountDue` = taxa de atraso +
 * danos decididos pelo Staff. Três cenários:
 *
 * 1. nada a cobrar → liberta a caução toda (cartão) ou reembolsa-a (MB WAY/Multibanco);
 * 2. menos do que a caução → captura só esse valor e o resto é libertado / reembolsado;
 * 3. mais do que a caução → captura a caução toda e cobra o excedente no cartão guardado.
 *
 * O que não se consegue cobrar (sem cartão guardado ou cobrança recusada) fica em dívida e é avisado ao
 * cliente e à equipa (`payment.deposit_settled`).
 */
class AcertoCaucaoService
{
    public function __construct(
        private readonly CaucaoService $caucoes,
        private readonly ReembolsoService $reembolsos,
        private readonly PagamentoQueryService $pagamentos,
    ) {}

    /**
     * @return array{payment_method: string|null, deposit: float, charged: float, returned: float, outstanding: float}
     *
     * @throws PaymentGatewayException gateway indisponível (o evento volta a ser tentado)
     */
    public function settle(int $reservationId, int $userId, float $amountDue): array
    {
        $amountDue = round(max(0.0, $amountDue), 2);
        $state = $this->pagamentos->depositState($reservationId);
        $method = $state['method'] ?? $this->pagamentos->paymentMethod($reservationId);
        $deposit = in_array($state['state'], ['held', 'charged', 'scheduled'], true) ? (float) $state['amount'] : 0.0;

        $result = $method === 'credit_card'
            ? $this->settleCard($reservationId, $amountDue, $state['state'] === 'held' ? $deposit : 0.0)
            : $this->settlePaidDeposit($reservationId, $amountDue, $state['state'] === 'charged' ? $deposit : 0.0);

        $result = ['payment_method' => $method, 'deposit' => round($deposit, 2)] + $result;

        DepositSettled::dispatch($reservationId, $userId, (string) $method, $result['deposit'], $result['charged'], $result['returned'], $result['outstanding']);

        return $result;
    }

    /** Cartão: a caução está só cativada; captura-se o necessário e o excedente cobra-se no cartão guardado. */
    private function settleCard(int $reservationId, float $amountDue, float $held): array
    {
        if ($amountDue <= 0) {
            $this->caucoes->release($reservationId);

            return ['charged' => 0.0, 'returned' => round($held, 2), 'outstanding' => 0.0];
        }

        $charged = $this->caucoes->capture($reservationId, $amountDue);

        return [
            'charged' => $charged,
            'returned' => round(max(0.0, $held - min($amountDue, $held)), 2),
            'outstanding' => round(max(0.0, $amountDue - $charged), 2),
        ];
    }

    /** MB WAY / Multibanco: a caução foi paga; fica a parte retida e devolve-se o resto por reembolso. */
    private function settlePaidDeposit(int $reservationId, float $amountDue, float $paid): array
    {
        $retained = round(min($amountDue, $paid), 2);
        $toReturn = round($paid - $retained, 2);

        DB::transaction(function () use ($reservationId, $retained, $toReturn) {
            if ($toReturn > 0) {
                $this->reembolsos->refund($reservationId, $toReturn);
            }

            Payment::query()
                ->where('reservations_id', $reservationId)
                ->where('type', 'deposit')
                ->where('status', 'completed')
                ->whereNull('captured_at')
                ->update($retained > 0 ? ['captured_at' => now()] : ['status' => 'refunded']);
        });

        return [
            'charged' => $retained,
            'returned' => $toReturn,
            'outstanding' => round(max(0.0, $amountDue - $retained), 2),
        ];
    }
}
