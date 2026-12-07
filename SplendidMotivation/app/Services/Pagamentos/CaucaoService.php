<?php

namespace App\Services\Pagamentos;

use App\Contracts\PaymentGateway;
use App\Events\Pagamentos\DepositHoldLost;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Models\Payment;
use App\Services\Reservas\ReservaService;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\SavedCardCharge;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Caução no cartão (linhas `payments` com `type = deposit` e `payment_method = credit_card`).
 *
 * Uma cativação no cartão expira ao fim de ~7 dias (5 nas cobranças sem o cliente presente na Visa),
 * por isso:
 * - uma reserva que começa mais tarde guarda o cartão e a caução fica `pending` com `authorize_on`;
 *   authorizeDue() cativa-a nesse dia;
 * - uma cativação ativa há mais de `deposit_renew_after_hours` é renovada (nova cativação, depois
 *   liberta-se a antiga) enquanto a reserva estiver confirmada ou a decorrer, ou enquanto o acerto da
 *   caução estiver por fechar (prazo para contestar ou revisão do Admin).
 *
 * Se o cartão recusar, a linha passa a `failed` e publica-se `payment.deposit_failed` (DepositHoldLost).
 * release()/capture() são para o acerto depois da devolução (AcertoCaucaoService). capture() nunca
 * cobra mais do que o valor cativado: o cartão guardado não é cobrado sem o cliente.
 */
class CaucaoService
{
    /** Estados da reserva em que a caução tem de estar garantida. */
    private const ACTIVE = ['confirmed', 'in_progress'];

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly ReservaService $reservas,
    ) {}

    /** Cativa as cauções adiadas que chegaram ao dia. @return int cativadas */
    public function authorizeDue(): int
    {
        $due = Payment::query()
            ->where('type', 'deposit')
            ->where('payment_method', 'credit_card')
            ->where('status', 'pending')
            ->whereNotNull('authorize_on')
            ->whereDate('authorize_on', '<=', today())
            ->orderBy('id')
            ->get();

        $statuses = $this->reservas->statusesByIds($due->pluck('reservations_id')->all());
        $count = 0;

        foreach ($due as $row) {
            $status = $statuses[$row->reservations_id] ?? null;

            if (! in_array($status, self::ACTIVE, true)) {
                // Reserva cancelada/terminada (ou ainda por confirmar): a caução já não se cativa.
                if ($status !== 'pending') {
                    $row->update(['status' => 'failed', 'authorize_on' => null]);
                }

                continue;
            }

            $count += $this->hold($row, 'caucao-'.$row->id.'-'.today()->toDateString()) ? 1 : 0;
        }

        return $count;
    }

    /** Renova as cativações perto de expirar. @return int renovadas */
    public function renewExpiring(): int
    {
        $expiring = Payment::query()
            ->where('type', 'deposit')
            ->where('payment_method', 'credit_card')
            ->where('status', 'completed')
            ->whereNull('captured_at')
            ->whereNotNull('gateway_payment_method_id')
            ->where('authorized_at', '<', now()->subHours((int) config('pagamentos.stripe.deposit_renew_after_hours')))
            ->orderBy('id')
            ->get();

        $statuses = $this->reservas->statusesByIds($expiring->pluck('reservations_id')->all());
        $settling = AcertoCaucaoService::openReservationIds();
        $count = 0;

        foreach ($expiring as $row) {
            $active = in_array($statuses[$row->reservations_id] ?? null, self::ACTIVE, true);

            if (! $active && ! in_array((int) $row->reservations_id, $settling, true)) {
                continue;
            }

            $old = (string) $row->transaction_reference;

            if ($this->hold($row, 'caucao-'.$row->id.'-'.now()->format('YmdH'))) {
                $count++;
                $this->releaseQuietly($old);
            }
        }

        return $count;
    }

    /**
     * Equipamento devolvido sem danos: liberta a caução no cartão. Idempotente.
     *
     * @throws PaymentGatewayException
     */
    public function release(int $reservationId): void
    {
        DB::transaction(function () use ($reservationId) {
            foreach ($this->activeHolds($reservationId) as $row) {
                $this->gateway->releaseDeposit('credit_card', (string) $row->transaction_reference);
                $row->update(['status' => 'refunded']);
            }

            // Cauções adiadas que nunca chegaram a ser cativadas.
            Payment::query()->where('reservations_id', $reservationId)->where('type', 'deposit')
                ->where('payment_method', 'credit_card')->where('status', 'pending')
                ->update(['status' => 'failed', 'authorize_on' => null]);
        });
    }

    /**
     * Acerto com valores a cobrar: captura `amount` da caução cativada, no máximo o valor cativado (o que
     * o cliente autorizou no checkout); o resto da cativação é libertado pelo gateway.
     *
     * @return float valor efetivamente capturado
     *
     * @throws PaymentGatewayException
     */
    public function capture(int $reservationId, float $amount): float
    {
        return DB::transaction(function () use ($reservationId, $amount) {
            $row = $this->activeHolds($reservationId)->first();

            if ($row === null || $amount <= 0) {
                return 0.0;
            }

            $fromHold = round(min($amount, (float) $row->amount), 2);
            $this->gateway->captureDeposit('credit_card', (string) $row->transaction_reference, $fromHold);
            $row->update(['captured_at' => now()]);

            return $fromHold;
        });
    }

    /** @return Collection<int, Payment> */
    private function activeHolds(int $reservationId)
    {
        return Payment::query()
            ->where('reservations_id', $reservationId)
            ->where('type', 'deposit')
            ->where('payment_method', 'credit_card')
            ->where('status', 'completed')
            ->whereNull('captured_at')
            ->whereNotNull('transaction_reference')
            ->lockForUpdate()
            ->get();
    }

    /** Nova cativação no cartão guardado para a linha. @return bool true se ficou cativada */
    private function hold(Payment $row, string $idempotencyKey): bool
    {
        if ($row->gateway_customer_id === null || $row->gateway_payment_method_id === null) {
            return $this->lost($row, __('Não há cartão guardado para cativar a caução.'));
        }

        try {
            $result = $this->gateway->chargeSavedCard(new SavedCardCharge(
                reservationId: (int) $row->reservations_id,
                description: __('Caução — reserva :ref', ['ref' => ReservaService::reference((int) $row->reservations_id)]),
                amount: (float) $row->amount,
                customerId: (string) $row->gateway_customer_id,
                paymentMethodId: (string) $row->gateway_payment_method_id,
                idempotencyKey: $idempotencyKey,
            ));
        } catch (PaymentGatewayException $e) {
            report($e); // tenta de novo na próxima hora

            return false;
        }

        if ($result->status !== PaymentResult::COMPLETED) {
            return $this->lost($row, $result->failureMessage);
        }

        $row->update([
            'status' => 'completed',
            'transaction_reference' => $result->paymentReference,
            'authorized_at' => now(),
            'authorize_on' => null,
        ]);

        return true;
    }

    private function lost(Payment $row, ?string $reason): bool
    {
        $row->update(['status' => 'failed', 'authorize_on' => null]);
        DepositHoldLost::dispatch((int) $row->reservations_id, (float) $row->amount, $reason);

        return false;
    }

    private function releaseQuietly(string $reference): void
    {
        try {
            $this->gateway->releaseDeposit('credit_card', $reference);
        } catch (PaymentGatewayException $e) {
            // A cativação antiga expira sozinha; não impede a renovação.
            Log::warning('Não foi possível libertar a cativação antiga da caução.', ['reference' => $reference, 'reason' => $e->getMessage()]);
        }
    }
}
