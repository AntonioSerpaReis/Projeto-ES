<?php

namespace App\Services\Pagamentos;

use App\Contracts\PaymentGateway;
use App\Events\Pagamentos\DepositHoldLost;
use App\Events\Pagamentos\PaymentConfirmed;
use App\Events\Pagamentos\PaymentFailed;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Exceptions\Pagamentos\PaymentNotAllowedException;
use App\Models\Payment;
use App\Models\PaymentCustomer;
use App\Models\PaymentWebhookEvent;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Reservas\CheckoutService;
use App\Services\Reservas\ReservaService;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\WebhookNotification;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pagamento do aluguer e da caução (pagamentosopenapi_1.yaml: POST /checkout/pagamento e
 * GET /checkout/sucesso/{id}) e confirmação pelos webhooks dos gateways.
 *
 * Lê e escreve só `payments`, `payment_customers`, `bills` e `payment_webhook_events`. Tudo o que é da
 * reserva (bloqueio, estado, valores) pede-se à Reservas API (CheckoutService/ReservaService); a reserva
 * é confirmada por ela ao receber `payment.confirmed` (Listeners/Reservas/ConfirmReservationOnPayment).
 *
 * Fluxo: (1) numa transação, bloqueia a reserva, valida e regista os pagamentos `pending`;
 * (2) fala com o gateway fora da transação; (3) grava o resultado. Um segundo pedido em paralelo
 * vê os pagamentos `pending` e é recusado (422), por isso o cliente nunca é cobrado duas vezes.
 *
 * Caução no cartão de uma reserva que começa depois da validade de uma cativação (~7 dias): fica
 * `pending` com `authorize_on` e o cartão guardado; o CaucaoService cativa-a perto da data. Não impede
 * a confirmação da reserva.
 */
class PagamentoService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly CheckoutService $checkout,
        private readonly ReservaService $reservas,
        private readonly FaturaService $faturas,
        private readonly PagamentoQueryService $queries,
        private readonly DividaService $dividas,
    ) {}

    /**
     * @param  array{payment_method: string, card_token?: string|null, mbway_phone?: string|null}  $data
     * @return array{result: PaymentResult, payments: Collection<int, Payment>}
     *
     * @throws PaymentNotAllowedException reserva paga, cancelada, expirada ou com pagamento em curso (422)
     * @throws PaymentGatewayException gateway indisponível (503)
     */
    public function pay(User $user, Reservation $reservation, array $data): array
    {
        $method = $data['payment_method'];
        $referenceExpiresOn = $method === 'reference'
            ? now()->addDays((int) config('pagamentos.eupago.multibanco_days'))->endOfDay()
            : null;

        // (1) Regista as tentativas de pagamento (aluguer + caução) como `pending`.
        [$rows, $authorizeOn] = DB::transaction(function () use ($reservation, $method) {
            // A Reservas API bloqueia a reserva até ao fim da transação e diz o estado e os valores.
            $snapshot = $this->checkout->lockForPayment($reservation->id)
                ?? throw new PaymentNotAllowedException(__('Reserva não encontrada.'));

            $this->assertPayable($reservation->id, $snapshot['status'], $snapshot['expired']);

            $summary = $snapshot['summary'];
            $deposit = $summary['deposit_amount'];
            $rows = collect([$this->newPayment($reservation->id, 'payment', round($summary['total_amount'] - $deposit, 2), $method)]);

            if ($deposit > 0) {
                // O cliente autorizou no checkout a cobrança de danos comprovados e do atraso até ao valor da caução.
                $rows->push(tap($this->newPayment($reservation->id, 'deposit', $deposit, $method))->update(['terms_accepted_at' => now()]));
            }

            return [$rows, $method === 'credit_card' && $deposit > 0 ? self::depositAuthorizeOn($snapshot['start_date']) : null];
        });

        $paymentRow = $rows->firstWhere('type', 'payment');
        $depositRow = $rows->firstWhere('type', 'deposit');

        // (2) Gateway (fora da transação: não segura o bloqueio da reserva durante o pedido HTTP).
        try {
            $result = $this->gateway->charge(new PaymentCharge(
                method: $method,
                reservationId: $reservation->id,
                description: __('Reserva :ref', ['ref' => ReservaService::reference($reservation->id)]),
                amount: (float) $paymentRow->amount,
                deposit: (float) ($depositRow?->amount ?? 0),
                idempotencyKey: 'pagamento-'.$paymentRow->id,
                customerEmail: $user->email,
                customerId: $user->id,
                cardToken: $data['card_token'] ?? null,
                mbwayPhone: $data['mbway_phone'] ?? null,
                referenceExpiresOn: $referenceExpiresOn,
                gatewayCustomerId: $method === 'credit_card' ? $this->customerId($user, 'stripe') : null,
                deferDeposit: $authorizeOn !== null,
            ));
        } catch (PaymentGatewayException $e) {
            Payment::query()->whereKey($rows->pluck('id'))->update(['status' => 'failed']);
            report($e);

            throw $e;
        }

        // (3) Resultado.
        DB::transaction(function () use ($result, $user, $rows, $paymentRow, $depositRow, $reservation, $method, $referenceExpiresOn, $authorizeOn) {
            $status = match ($result->status) {
                PaymentResult::COMPLETED => 'completed',
                PaymentResult::FAILED => 'failed',
                default => 'pending',
            };

            // Marca e últimos 4 dígitos do cartão ("Visa •••• 4242"), quando o gateway os devolve.
            $card = ['card_brand' => $result->cardBrand, 'card_last4' => $result->cardLast4];

            $paymentRow->fill(['status' => $status, 'transaction_reference' => $result->paymentReference] + $card)->save();

            if ($depositRow !== null) {
                $deferred = $result->depositStatus === PaymentResult::DEFERRED && $status !== 'failed';

                $depositRow->fill([
                    'status' => $deferred ? 'pending' : $status,
                    'transaction_reference' => $deferred ? null : ($result->depositReference ?? $result->paymentReference),
                    'authorize_on' => $deferred ? $authorizeOn : null,
                    'authorized_at' => $method === 'credit_card' && ! $deferred && $status !== 'failed' ? now() : null,
                ] + $card);
            }

            // Cartão guardado para cativar/renovar a caução e cobrar danos sem o cliente presente.
            if ($method === 'credit_card' && $result->gatewayCustomerId !== null) {
                $this->rememberCustomer($user, 'stripe', $result->gatewayCustomerId);
                $depositRow?->fill([
                    'gateway_customer_id' => $result->gatewayCustomerId,
                    'gateway_payment_method_id' => $result->paymentMethodId,
                ]);
            }

            $depositRow?->save();

            if ($result->status === PaymentResult::COMPLETED) {
                $this->finalize($reservation->id, $method, $rows);
            } elseif ($result->status === PaymentResult::FAILED) {
                PaymentFailed::dispatch($reservation->id, $method, $result->failureMessage);
            } elseif ($referenceExpiresOn !== null) {
                // A referência Multibanco paga-se até ao fim do prazo: o stock fica bloqueado até lá.
                $this->checkout->extendHold($reservation->id, $referenceExpiresOn);
            }
        });

        return ['result' => $result, 'payments' => $rows->map->fresh()];
    }

    /**
     * Aplica um webhook já verificado. Idempotente: o mesmo evento (provider + id) só conta uma vez
     * e os pagamentos só mudam de `pending` para `completed`/`failed`.
     *
     * @return bool false se o evento já tinha sido processado
     */
    public function handleWebhook(WebhookNotification $notification): bool
    {
        if ($notification->type === WebhookNotification::IGNORED) {
            return true;
        }

        try {
            return DB::transaction(function () use ($notification) {
                $reservationExists = $notification->reservationId !== null
                    && $this->reservas->exists($notification->reservationId);

                PaymentWebhookEvent::query()->create([
                    'provider' => $notification->provider,
                    'event_id' => $notification->eventId,
                    'type' => $notification->type,
                    'reservations_id' => $reservationExists ? $notification->reservationId : null,
                    'processed_at' => now(),
                ]);

                $this->apply($notification);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false; // repetido pelo gateway
        }
    }

    /**
     * A reserva expirou sem pagamento (`reservation.expired`): as tentativas que ficaram a meio
     * (ex.: MB WAY não aceite) passam a `failed`. Um pagamento que ainda chegue é tratado no webhook.
     *
     * @return int pagamentos marcados como falhados
     */
    public function failPending(int $reservationId): int
    {
        return Payment::query()
            ->where('reservations_id', $reservationId)
            ->whereIn('type', ['payment', 'deposit'])
            ->where('status', 'pending')
            ->update(['status' => 'failed']);
    }

    /**
     * Dados do ecrã "Pedido confirmado" (GET /checkout/sucesso/{id}).
     *
     * @return array<string, mixed>
     */
    public function receipt(Reservation $reservation, User $user): array
    {
        $reservation->loadMissing('items');

        $payments = Payment::query()
            ->where('reservations_id', $reservation->id)
            ->whereIn('type', ['payment', 'deposit'])
            ->get();

        $completed = $payments->where('status', 'completed');
        $latest = $payments->where('type', 'payment')->sortByDesc('id')->first();

        $statusMessage = match (true) {
            in_array($reservation->status, ['confirmed', 'in_progress', 'completed'], true) => __('Reserva confirmada. Os detalhes e a fatura ficam no histórico de reservas.'),
            $reservation->status === 'cancelled' => __('Esta reserva foi cancelada.'),
            $latest?->status === 'pending' && $latest->payment_method === 'mbway' => __('Aceite o pagamento na app MB WAY para confirmar a reserva.'),
            $latest?->status === 'pending' && $latest->payment_method === 'reference' => __('A reserva fica confirmada assim que a referência Multibanco for paga.'),
            default => __('A reserva ainda não está paga.'),
        };

        return [
            'order_reference' => ReservaService::reference($reservation->id),
            'status_message' => $statusMessage,
            'start_date' => $reservation->items->min(fn ($i) => $i->start_date->toDateString()),
            'end_date' => $reservation->items->max(fn ($i) => $i->end_date->toDateString()),
            'payment_method' => $this->queries->paymentMethod($reservation->id) ?? $latest?->payment_method,
            'deposit_amount' => round((float) $completed->where('type', 'deposit')->sum('amount'), 2),
            'total_paid' => round((float) $completed->sum('amount'), 2),
        ];
    }

    /** Estado da última tentativa de pagamento do aluguer (pending, completed, failed) ou null. */
    public function latestAttemptStatus(int $reservationId): ?string
    {
        return Payment::query()->where('reservations_id', $reservationId)->where('type', 'payment')
            ->latest('id')->value('status');
    }

    /** Dia em que a caução no cartão é cativada, ou null se pode ser já (a reserva começa em breve). */
    public static function depositAuthorizeOn(?string $startDate): ?CarbonInterface
    {
        if ($startDate === null) {
            return null;
        }

        $start = Carbon::parse($startDate)->startOfDay();

        if ($start->lte(today()->addDays((int) config('pagamentos.stripe.deposit_hold_max_days')))) {
            return null;
        }

        return $start->subDays((int) config('pagamentos.stripe.deposit_authorize_days_before'));
    }

    private function apply(WebhookNotification $notification): void
    {
        $rows = $this->rowsFor($notification);

        if ($rows->isEmpty()) {
            Log::info('Webhook de pagamento sem pagamentos associados.', [
                'provider' => $notification->provider,
                'event_id' => $notification->eventId,
                'reservation_id' => $notification->reservationId,
            ]);

            return;
        }

        $reservationId = (int) $rows->first()->reservations_id;
        $method = (string) $rows->first()->payment_method;

        // Pagamento do que ficou em dívida depois do acerto da caução: não mexe na reserva nem na fatura.
        if ($rows->every(fn (Payment $row) => $row->type === 'damage')) {
            $this->applyDebt($notification, $rows, $reservationId);

            return;
        }

        if ($notification->type === WebhookNotification::FAILED || $notification->type === WebhookNotification::CANCELED) {
            $this->applyFailure($notification, $rows, $reservationId, $method);

            return;
        }

        $toComplete = match (true) {
            // Stripe: cada PaymentIntent é uma linha (aluguer = succeeded; caução = authorized).
            $notification->provider === 'stripe' && $notification->type === WebhookNotification::SUCCEEDED => $rows->where('type', 'payment'),
            $notification->provider === 'stripe' && $notification->type === WebhookNotification::AUTHORIZED => $rows->where('type', 'deposit'),
            // Eupago: uma só cobrança paga o aluguer e a caução.
            default => $rows,
        };

        $expected = round((float) $toComplete->sum('amount'), 2);

        if ($notification->amount !== null && $notification->amount + 0.01 < $expected) {
            Log::warning('Webhook de pagamento com valor inferior ao esperado: pagamento não confirmado.', [
                'provider' => $notification->provider,
                'event_id' => $notification->eventId,
                'expected' => $expected,
                'received' => $notification->amount,
            ]);

            return;
        }

        $changed = false;
        foreach ($toComplete as $row) {
            if (in_array($row->status, ['pending', 'failed'], true)) {
                $row->status = 'completed';
                // Eupago: guarda o trid (o reembolso pede-o).
                if ($notification->provider === 'eupago' && $notification->transactionReference !== null) {
                    $row->transaction_reference = $notification->transactionReference;
                }
                $row->save();
                $changed = true;
            }
        }

        // Fica confirmado quando o aluguer e a caução desta tentativa estão concluídos (uma caução
        // adiada, a cativar perto da data, não conta).
        $attempt = Payment::query()
            ->where('reservations_id', $reservationId)
            ->whereIn('type', ['payment', 'deposit'])
            ->whereIn('status', ['pending', 'completed'])
            ->get();
        $waiting = $attempt->where('status', 'pending')->filter(fn (Payment $p) => $p->authorize_on === null);

        if ($changed && $waiting->isEmpty() && $attempt->where('type', 'payment')->contains('status', 'completed')) {
            $this->finalize($reservationId, $method, $attempt->where('status', 'completed'));
        }
    }

    /**
     * @param  Collection<int, Payment>  $rows  linhas `type = damage`
     */
    private function applyDebt(WebhookNotification $notification, Collection $rows, int $reservationId): void
    {
        $pending = $rows->whereIn('status', ['pending', 'failed']);

        if ($notification->type === WebhookNotification::FAILED || $notification->type === WebhookNotification::CANCELED) {
            $pending->where('status', 'pending')->each(fn (Payment $row) => $row->update(['status' => 'failed']));

            return;
        }

        if ($notification->type !== WebhookNotification::SUCCEEDED
            || ($notification->amount !== null && $notification->amount + 0.01 < round((float) $rows->sum('amount'), 2))) {
            return;
        }

        $pending->each(function (Payment $row) use ($notification) {
            $row->status = 'completed';
            if ($notification->provider === 'eupago' && $notification->transactionReference !== null) {
                $row->transaction_reference = $notification->transactionReference;
            }
            $row->save();
        });

        $this->dividas->markPaid($reservationId);
    }

    /**
     * @param  Collection<int, Payment>  $rows
     */
    private function applyFailure(WebhookNotification $notification, Collection $rows, int $reservationId, string $method): void
    {
        $pending = $rows->where('status', 'pending');

        if ($pending->isNotEmpty()) {
            $pending->each(fn (Payment $row) => $row->update(['status' => 'failed']));
            PaymentFailed::dispatch($reservationId, $method, $notification->message);

            return;
        }

        // Cativação da caução que ainda contávamos como ativa foi cancelada pelo gateway: expirou.
        // (Quando somos nós a libertá-la, a linha já passou a `refunded` antes do webhook chegar.)
        if ($notification->type === WebhookNotification::CANCELED) {
            $rows->where('type', 'deposit')
                ->where('status', 'completed')
                ->whereNull('captured_at')
                ->each(function (Payment $row) {
                    $row->update(['status' => 'failed']);
                    DepositHoldLost::dispatch($row->reservations_id, (float) $row->amount, __('A cativação da caução expirou.'));
                });
        }
    }

    /**
     * Pagamentos a que o webhook se refere, bloqueados até ao fim da transação.
     *
     * @return Collection<int, Payment>
     */
    private function rowsFor(WebhookNotification $notification): Collection
    {
        $query = Payment::query()->whereIn('type', ['payment', 'deposit', 'damage'])->lockForUpdate();

        if ($notification->provider === 'stripe') {
            return $notification->transactionReference === null
                ? collect()
                : $query->where('payment_method', 'credit_card')
                    ->where('transaction_reference', $notification->transactionReference)
                    ->get();
        }

        if ($notification->reservationId === null) {
            return collect();
        }

        $rows = (clone $query)->where('reservations_id', $notification->reservationId)
            ->whereIn('payment_method', ['mbway', 'reference'])
            ->where('status', 'pending')
            ->get();

        // Dinheiro que chega depois de a tentativa ter sido dada como falhada (ex.: a reserva expirou):
        // regista-se na mesma (a reserva cancelada é reembolsada). Procura a última tentativa com esse valor.
        if ($rows->isEmpty() && $notification->type === WebhookNotification::SUCCEEDED && $notification->amount !== null) {
            $failed = (clone $query)->where('reservations_id', $notification->reservationId)
                ->whereIn('payment_method', ['mbway', 'reference'])
                ->where('status', 'failed')
                ->orderByDesc('id')
                ->get()
                ->groupBy(fn (Payment $p) => $p->created_at->toDateTimeString());

            $rows = $failed->first(fn (Collection $attempt) => abs((float) $attempt->sum('amount') - $notification->amount) < 0.01) ?? collect();
        }

        return $rows;
    }

    /**
     * Pagamento concluído: emite a fatura e publica `payment.confirmed` (depois do commit).
     *
     * @param  Collection<int, Payment>  $rows
     */
    private function finalize(int $reservationId, string $method, Collection $rows): void
    {
        // Pagamento que chega para uma reserva já cancelada: não se fatura (a Reservas API pede o reembolso).
        if (($this->reservas->statusesByIds([$reservationId])[$reservationId] ?? null) !== 'cancelled') {
            $this->faturas->issueForReservation($reservationId, $this->checkout->financialSummaryForId($reservationId));
        }

        $completed = $rows->where('status', 'completed');

        PaymentConfirmed::dispatch(
            $reservationId,
            $method,
            round((float) $completed->sum('amount'), 2),
            $completed->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
        );
    }

    /**
     * @throws PaymentNotAllowedException
     */
    private function assertPayable(int $reservationId, string $status, bool $expired): void
    {
        if ($status === 'cancelled') {
            throw new PaymentNotAllowedException(__('Esta reserva foi cancelada.'));
        }

        if ($status !== 'pending') {
            throw new PaymentNotAllowedException(__('Esta reserva já está paga.'));
        }

        if ($expired) {
            throw new PaymentNotAllowedException(__('O tempo para pagar esta reserva expirou. Faça o checkout de novo.'));
        }

        $previous = Payment::query()
            ->where('reservations_id', $reservationId)
            ->whereIn('type', ['payment', 'deposit'])
            ->whereIn('status', ['pending', 'completed'])
            ->get();

        if ($previous->where('type', 'payment')->contains('status', 'completed')) {
            throw new PaymentNotAllowedException(__('Esta reserva já está paga.'));
        }

        foreach ($previous as $payment) {
            // Um MB WAY que não foi aceite a tempo na app deixa de contar: o cliente pode tentar de novo.
            if ($payment->payment_method === 'mbway'
                && $payment->created_at->lt(now()->subMinutes((int) config('pagamentos.eupago.mbway_minutes')))) {
                $payment->update(['status' => 'failed']);

                continue;
            }

            throw new PaymentNotAllowedException($payment->payment_method === 'reference'
                ? __('Já foi gerada uma referência Multibanco para esta reserva.')
                : __('Já há um pagamento em curso para esta reserva.'));
        }
    }

    private function customerId(User $user, string $provider): ?string
    {
        return PaymentCustomer::query()->where('user_id', $user->id)->where('provider', $provider)->value('customer_id');
    }

    private function rememberCustomer(User $user, string $provider, string $customerId): void
    {
        PaymentCustomer::query()->updateOrCreate(
            ['user_id' => $user->id, 'provider' => $provider],
            ['customer_id' => $customerId],
        );
    }

    private function newPayment(int $reservationId, string $type, float $amount, string $method): Payment
    {
        return Payment::query()->create([
            'reservations_id' => $reservationId,
            'type' => $type,
            'amount' => $amount,
            'status' => 'pending',
            'payment_method' => $method,
            'transaction_reference' => null,
        ]);
    }
}
