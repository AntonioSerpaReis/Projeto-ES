<?php

namespace App\Services\Pagamentos;

use App\Contracts\PaymentGateway;
use App\Events\Pagamentos\DebtPaid;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Exceptions\Pagamentos\SettlementNotAllowedException;
use App\Models\DepositSettlement;
use App\Models\Payment;
use App\Models\PaymentCustomer;
use App\Models\User;
use App\Services\Reservas\ReservaService;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use Illuminate\Support\Facades\DB;

/**
 * Pagamento, pelo cliente, do que ficou em dívida depois do acerto da caução (pagamentosopenapi_1.yaml:
 * POST /acertos/{id}/pagamento). Nunca é cobrado automaticamente: o cliente escolhe o meio (cartão novo
 * pelo Stripe.js, MB WAY ou Multibanco) e paga. Regista uma linha `payments` com `type = damage`;
 * MB WAY e Multibanco ficam `pending` até ao webhook (PagamentoService chama markPaid()).
 */
class DividaService
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    /**
     * @param  array{payment_method: string, card_token?: string|null, mbway_phone?: string|null}  $data
     * @return array{result: PaymentResult, payment: Payment, settlement: DepositSettlement}
     *
     * @throws SettlementNotAllowedException nada a pagar ou pagamento em curso (409)
     * @throws PaymentGatewayException gateway indisponível (503)
     */
    public function pay(User $user, DepositSettlement $settlement, array $data): array
    {
        $method = $data['payment_method'];
        $referenceExpiresOn = $method === 'reference'
            ? now()->addDays((int) config('pagamentos.eupago.multibanco_days'))->endOfDay()
            : null;

        $row = DB::transaction(function () use ($settlement, $method) {
            $settlement = DepositSettlement::query()->lockForUpdate()->findOrFail($settlement->id);

            if ($settlement->status !== DepositSettlement::SETTLED || (float) $settlement->outstanding <= 0 || $settlement->outstanding_paid_at !== null) {
                throw new SettlementNotAllowedException(__('Não há nenhum valor em dívida para pagar.'));
            }

            $this->assertNoPaymentInProgress((int) $settlement->reservations_id);

            return Payment::query()->create([
                'reservations_id' => $settlement->reservations_id,
                'type' => 'damage',
                'amount' => $settlement->outstanding,
                'status' => 'pending',
                'payment_method' => $method,
            ]);
        });

        $reservationId = (int) $settlement->reservations_id;

        try {
            $result = $this->gateway->charge(new PaymentCharge(
                method: $method,
                reservationId: $reservationId,
                description: __('Atraso e danos — reserva :ref', ['ref' => ReservaService::reference($reservationId)]),
                amount: (float) $row->amount,
                deposit: 0.0,
                idempotencyKey: 'divida-'.$row->id,
                customerEmail: $user->email,
                customerId: $user->id,
                cardToken: $data['card_token'] ?? null,
                mbwayPhone: $data['mbway_phone'] ?? null,
                referenceExpiresOn: $referenceExpiresOn,
                gatewayCustomerId: $method === 'credit_card'
                    ? PaymentCustomer::query()->where('user_id', $user->id)->where('provider', 'stripe')->value('customer_id')
                    : null,
            ));
        } catch (PaymentGatewayException $e) {
            $row->update(['status' => 'failed']);
            report($e);

            throw $e;
        }

        DB::transaction(function () use ($row, $result, $user, $method, $reservationId) {
            $row->update([
                'status' => match ($result->status) {
                    PaymentResult::COMPLETED => 'completed',
                    PaymentResult::FAILED => 'failed',
                    default => 'pending',
                },
                'transaction_reference' => $result->paymentReference,
                'card_brand' => $result->cardBrand,
                'card_last4' => $result->cardLast4,
            ]);

            if ($method === 'credit_card' && $result->gatewayCustomerId !== null) {
                PaymentCustomer::query()->updateOrCreate(
                    ['user_id' => $user->id, 'provider' => 'stripe'],
                    ['customer_id' => $result->gatewayCustomerId],
                );
            }

            if ($result->status === PaymentResult::COMPLETED) {
                $this->markPaid($reservationId);
            }
        });

        return ['result' => $result, 'payment' => $row->fresh(), 'settlement' => $settlement->fresh()];
    }

    /** A dívida foi paga (pagamento imediato ou webhook): fecha-a e publica `payment.debt_paid`. Idempotente. */
    public function markPaid(int $reservationId): void
    {
        $settlement = DepositSettlement::query()->where('reservations_id', $reservationId)->lockForUpdate()->first();

        if ($settlement === null || $settlement->outstanding_paid_at !== null) {
            return;
        }

        $settlement->update(['outstanding_paid_at' => now()]);

        DebtPaid::dispatch($settlement);
    }

    /** @throws SettlementNotAllowedException */
    private function assertNoPaymentInProgress(int $reservationId): void
    {
        $pending = Payment::query()->where('reservations_id', $reservationId)->where('type', 'damage')->where('status', 'pending')->get();

        foreach ($pending as $payment) {
            // Um MB WAY que não foi aceite a tempo na app deixa de contar: o cliente pode tentar de novo.
            if ($payment->payment_method === 'mbway'
                && $payment->created_at->lt(now()->subMinutes((int) config('pagamentos.eupago.mbway_minutes')))) {
                $payment->update(['status' => 'failed']);

                continue;
            }

            throw new SettlementNotAllowedException($payment->payment_method === 'reference'
                ? __('Já foi gerada uma referência Multibanco para este valor.')
                : __('Já há um pagamento em curso para este valor.'));
        }
    }
}
