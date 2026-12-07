<?php

namespace Tests\Feature\Pagamentos;

use App\Contracts\PaymentGateway;
use App\Events\Pagamentos\DepositHoldLost;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Jobs\Pagamentos\ManterCaucoesCartao;
use App\Jobs\Pagamentos\ProcessarReembolsosPendentes;
use App\Jobs\Reservas\ExpirePendingReservations;
use App\Models\Bill;
use App\Models\DepositSettlement;
use App\Models\Equipment;
use App\Models\Payment;
use App\Models\PaymentCustomer;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Services\Pagamentos\CaucaoService;
use App\Services\Pagamentos\PagamentoService;
use App\Services\Pagamentos\ReembolsoService;
use App\Services\Reservas\ReservaService;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\RefundResult;
use App\Support\Pagamentos\SavedCardCharge;
use App\Support\Pagamentos\WebhookNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Caução no cartão (adiada, cativada perto da data, renovada, libertada/capturada), reembolsos reais
 * no gateway, anulação da fatura e pagamentos de reservas expiradas. O gateway é sempre mockado.
 */
class CaucaoEReembolsosTest extends TestCase
{
    use RefreshDatabase;

    /** Reserva de 2 × 100 €/dia, 3 dias: aluguer 738 (com IVA) + caução 100 = 838. */
    private function reservation(string $status = 'pending', int $startsInDays = 10, ?User $user = null): Reservation
    {
        $equipment = Equipment::factory()->create(['daily_rate' => 100, 'security_deposit' => 50, 'stock_total' => 5]);
        $reservation = Reservation::factory()->create([
            'user_id' => ($user ?? User::factory()->create())->id,
            'status' => $status, 'total_amount' => 838, 'delivery_method' => 'pickup', 'delivery_address' => null, 'pickup_datetime' => null,
            'expires_at' => $status === 'pending' ? now()->addMinutes(10) : null,
        ]);
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id, 'equipment_id' => $equipment->id, 'quantity' => 2, 'price_per_day' => 100,
            'start_date' => now()->addDays($startsInDays)->toDateString(), 'end_date' => now()->addDays($startsInDays + 3)->toDateString(),
        ]);

        return $reservation;
    }

    private function pay(User $user, Reservation $reservation, string $method = 'credit_card'): void
    {
        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', array_filter([
            'reservations_id' => $reservation->id,
            'deposit_terms_accepted' => true,
            'payment_method' => $method,
            'card_token' => $method === 'credit_card' ? 'pm_card_visa' : null,
            'mbway_phone' => $method === 'mbway' ? '+351912345678' : null,
        ]))->assertOk();
    }

    /** Pagamento por cartão já feito: aluguer cobrado + caução cativada (ou adiada). */
    private function paidByCard(Reservation $reservation, string $depositStatus = 'completed', array $deposit = []): void
    {
        Payment::factory()->create([
            'reservations_id' => $reservation->id, 'type' => 'payment', 'amount' => 738, 'status' => 'completed',
            'payment_method' => 'credit_card', 'transaction_reference' => 'pi_payment',
        ]);
        Payment::factory()->create(array_merge([
            'reservations_id' => $reservation->id, 'type' => 'deposit', 'amount' => 100, 'status' => $depositStatus,
            'payment_method' => 'credit_card', 'transaction_reference' => $depositStatus === 'completed' ? 'pi_hold' : null,
            'gateway_customer_id' => 'cus_1', 'gateway_payment_method_id' => 'pm_1', 'card_brand' => 'visa', 'card_last4' => '4242',
            'authorized_at' => $depositStatus === 'completed' ? now() : null,
        ], $deposit));
    }

    // ---------- Caução adiada no checkout ----------

    public function test_card_deposit_is_deferred_for_a_rental_that_starts_after_the_hold_would_expire(): void
    {
        $user = User::factory()->create();
        $reservation = $this->reservation(startsInDays: 10, user: $user);

        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldReceive('charge')->once()
            ->withArgs(fn (PaymentCharge $c) => $c->deferDeposit === true && $c->gatewayCustomerId === null && $c->deposit === 100.0)
            ->andReturn(new PaymentResult(PaymentResult::COMPLETED, 'pi_payment', depositStatus: PaymentResult::DEFERRED, gatewayCustomerId: 'cus_new', paymentMethodId: 'pm_saved')));

        $this->pay($user, $reservation);

        $this->assertSame('confirmed', $reservation->fresh()->status);
        $deposit = Payment::query()->where('reservations_id', $reservation->id)->where('type', 'deposit')->sole();
        $this->assertSame('pending', $deposit->status);
        $this->assertSame(now()->addDays(8)->toDateString(), $deposit->authorize_on->toDateString());
        $this->assertNull($deposit->transaction_reference);
        $this->assertSame(['cus_new', 'pm_saved'], [$deposit->gateway_customer_id, $deposit->gateway_payment_method_id]);
        $this->assertSame('cus_new', PaymentCustomer::query()->where('user_id', $user->id)->value('customer_id'));
        $this->assertSame('paid', Bill::query()->where('reservations_id', $reservation->id)->value('status'));
    }

    public function test_card_deposit_is_held_now_when_the_rental_starts_soon_and_the_customer_is_reused(): void
    {
        $user = User::factory()->create();
        PaymentCustomer::query()->create(['user_id' => $user->id, 'provider' => 'stripe', 'customer_id' => 'cus_existing']);
        $reservation = $this->reservation(startsInDays: 3, user: $user);

        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldReceive('charge')->once()
            ->withArgs(fn (PaymentCharge $c) => $c->deferDeposit === false && $c->gatewayCustomerId === 'cus_existing')
            ->andReturn(new PaymentResult(PaymentResult::COMPLETED, 'pi_payment', 'pi_hold', gatewayCustomerId: 'cus_existing', paymentMethodId: 'pm_saved')));

        $this->pay($user, $reservation);

        $deposit = Payment::query()->where('reservations_id', $reservation->id)->where('type', 'deposit')->sole();
        $this->assertSame(['completed', 'pi_hold'], [$deposit->status, $deposit->transaction_reference]);
        $this->assertNotNull($deposit->authorized_at);
        $this->assertSame(1, PaymentCustomer::query()->count());
    }

    // ---------- Job de hora a hora ----------

    public function test_due_deferred_deposits_are_held_on_the_saved_card(): void
    {
        $reservation = $this->reservation('confirmed', startsInDays: 2);
        $this->paidByCard($reservation, 'pending', ['authorize_on' => today()->toDateString()]);

        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldReceive('chargeSavedCard')->once()
            ->withArgs(fn (SavedCardCharge $c) => $c->customerId === 'cus_1' && $c->paymentMethodId === 'pm_1' && $c->amount === 100.0 && ! $c->capture)
            ->andReturn(new PaymentResult(PaymentResult::COMPLETED, 'pi_new_hold')));

        dispatch(new ManterCaucoesCartao);

        $deposit = Payment::query()->where('type', 'deposit')->sole();
        $this->assertSame(['completed', 'pi_new_hold'], [$deposit->status, $deposit->transaction_reference]);
        $this->assertNull($deposit->authorize_on);
        $this->assertNotNull($deposit->authorized_at);
    }

    public function test_a_declined_deferred_deposit_is_flagged(): void
    {
        Event::fake([DepositHoldLost::class]);
        $reservation = $this->reservation('confirmed', startsInDays: 2);
        $this->paidByCard($reservation, 'pending', ['authorize_on' => today()->toDateString()]);

        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldReceive('chargeSavedCard')->once()
            ->andReturn(PaymentResult::failed('O cartão foi recusado.')));

        $this->assertSame(0, app(CaucaoService::class)->authorizeDue());

        $this->assertSame('failed', Payment::query()->where('type', 'deposit')->value('status'));
        Event::assertDispatched(DepositHoldLost::class, fn (DepositHoldLost $e) => $e->reservationId === $reservation->id && $e->amount === 100.0);
    }

    public function test_deferred_deposit_of_a_cancelled_reservation_is_not_held(): void
    {
        $reservation = $this->reservation('cancelled', startsInDays: 2);
        $this->paidByCard($reservation, 'pending', ['authorize_on' => today()->toDateString()]);
        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldNotReceive('chargeSavedCard'));

        app(CaucaoService::class)->authorizeDue();

        $this->assertSame('failed', Payment::query()->where('type', 'deposit')->value('status'));
    }

    public function test_old_holds_are_renewed_and_the_old_one_released(): void
    {
        $reservation = $this->reservation('confirmed', startsInDays: 1);
        $this->paidByCard($reservation, 'completed', ['authorized_at' => now()->subHours(100)]);
        $fresh = $this->reservation('confirmed', startsInDays: 1);
        $this->paidByCard($fresh, 'completed', ['authorized_at' => now()->subHours(10), 'transaction_reference' => 'pi_fresh']);

        $this->mock(PaymentGateway::class, function (MockInterface $m) {
            $m->shouldReceive('chargeSavedCard')->once()->andReturn(new PaymentResult(PaymentResult::COMPLETED, 'pi_renewed'));
            $m->shouldReceive('releaseDeposit')->once()->with('credit_card', 'pi_hold');
        });

        $this->assertSame(1, app(CaucaoService::class)->renewExpiring());
        $this->assertSame('pi_renewed', Payment::query()->where('reservations_id', $reservation->id)->where('type', 'deposit')->value('transaction_reference'));
    }

    public function test_release_and_capture_never_charge_more_than_the_hold(): void
    {
        $returned = $this->reservation('confirmed', startsInDays: 0);
        $this->paidByCard($returned);
        $damaged = $this->reservation('confirmed', startsInDays: 0);
        $this->paidByCard($damaged, 'completed', ['transaction_reference' => 'pi_hold_2']);

        $this->mock(PaymentGateway::class, function (MockInterface $m) {
            $m->shouldReceive('releaseDeposit')->once()->with('credit_card', 'pi_hold');
            $m->shouldReceive('captureDeposit')->once()->with('credit_card', 'pi_hold_2', 100.0);
            $m->shouldNotReceive('chargeSavedCard'); // o cartão guardado nunca é cobrado sem o cliente
        });

        app(CaucaoService::class)->release($returned->id);
        $this->assertSame(100.0, app(CaucaoService::class)->capture($damaged->id, 150.0));

        $this->assertSame('refunded', Payment::query()->where('reservations_id', $returned->id)->where('type', 'deposit')->value('status'));
        $this->assertDatabaseCount('payments', 4);
    }

    public function test_holds_are_renewed_while_the_settlement_is_open(): void
    {
        $reservation = $this->reservation('completed', startsInDays: -6);
        $this->paidByCard($reservation, 'completed', ['authorized_at' => now()->subDays(5)]);
        DepositSettlement::query()->create([
            'reservations_id' => $reservation->id, 'user_id' => $reservation->user_id, 'status' => 'proposed',
            'payment_method' => 'credit_card', 'deposit' => 100, 'late_fee' => 20, 'contest_deadline' => now()->addDay(),
        ]);

        $this->mock(PaymentGateway::class, function (MockInterface $m) {
            $m->shouldReceive('chargeSavedCard')->once()->andReturn(new PaymentResult(PaymentResult::COMPLETED, 'pi_renewed'));
            $m->shouldReceive('releaseDeposit')->once()->with('credit_card', 'pi_hold');
        });

        $this->assertSame(1, app(CaucaoService::class)->renewExpiring());
        $this->assertSame('pi_renewed', Payment::query()->where('reservations_id', $reservation->id)->where('type', 'deposit')->value('transaction_reference'));
    }

    // ---------- Reembolsos ----------

    public function test_cancelling_a_card_reservation_releases_the_hold_and_refunds_the_rest(): void
    {
        $user = User::factory()->create();
        $reservation = $this->reservation('confirmed', startsInDays: 5, user: $user);
        $this->paidByCard($reservation);
        Bill::factory()->create(['reservations_id' => $reservation->id, 'status' => 'paid']);

        $this->mock(PaymentGateway::class, function (MockInterface $m) {
            $m->shouldReceive('releaseDeposit')->once()->with('credit_card', 'pi_hold');
            $m->shouldReceive('refund')->once()
                ->withArgs(fn ($method, $reference, $amount, $key) => $method === 'credit_card' && $reference === 'pi_payment' && $amount === 738.0 && str_starts_with($key, 'refund-'))
                ->andReturn(new RefundResult(RefundResult::COMPLETED, 're_1'));
        });

        $this->actingAs($user)->postJson("/api/v1/reservas/{$reservation->id}/cancelar", ['reason' => 'change_of_plans'])->assertOk();

        $this->assertDatabaseHas('payments', ['reservations_id' => $reservation->id, 'type' => 'refund', 'amount' => 838, 'status' => 'completed', 'transaction_reference' => 're_1']);
        $this->assertSame('refunded', Payment::query()->where('reservations_id', $reservation->id)->where('type', 'deposit')->value('status'));
        // Fatura anulada (listener de reservation.cancelled) mas ainda visível como anulada.
        $this->assertSame('cancelled', Bill::query()->where('reservations_id', $reservation->id)->value('status'));
        $this->actingAs($user)->getJson("/api/v1/reservas/{$reservation->id}/fatura")->assertOk()->assertJsonPath('status', 'cancelled');
    }

    public function test_mbway_refund_without_credentials_stays_pending_and_is_retried(): void
    {
        $reservation = $this->reservation('confirmed', startsInDays: 5);
        foreach (['payment' => 738, 'deposit' => 100] as $type => $amount) {
            Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => $type, 'amount' => $amount, 'status' => 'completed', 'payment_method' => 'mbway', 'transaction_reference' => '555']);
        }

        $this->mock(PaymentGateway::class, function (MockInterface $m) {
            $m->shouldReceive('refund')->once()->andThrow(new PaymentGatewayException('Sem credenciais.'));
            $m->shouldReceive('refund')->once()->with('mbway', '555', 838.0, \Mockery::type('string'))->andReturn(new RefundResult(RefundResult::PENDING, 'rf_9'));
        });

        app(ReservaService::class)->cancel($reservation, 'change_of_plans');
        $refund = app(ReembolsoService::class)->refundReservation($reservation->id);
        $this->assertSame('pending', $refund->fresh()->status);

        $refund->forceFill(['created_at' => now()->subMinutes(10)])->save();
        dispatch(new ProcessarReembolsosPendentes);

        $this->assertSame(['pending', 'rf_9'], [$refund->fresh()->status, $refund->fresh()->transaction_reference]);
    }

    // ---------- Reservas expiradas ----------

    public function test_expiring_a_reservation_fails_its_pending_payments_and_a_late_payment_is_refunded_without_invoice(): void
    {
        $reservation = $this->reservation();
        foreach (['payment' => 738, 'deposit' => 100] as $type => $amount) {
            Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => $type, 'amount' => $amount, 'status' => 'pending', 'payment_method' => 'mbway']);
        }
        $reservation->update(['expires_at' => now()->subHour()]);

        dispatch(new ExpirePendingReservations);

        $this->assertSame('cancelled', $reservation->fresh()->status);
        $this->assertSame(['failed'], Payment::query()->where('reservations_id', $reservation->id)->pluck('status')->unique()->values()->all());

        // O cliente aceita o MB WAY depois: o dinheiro fica registado e é reembolsado, sem fatura.
        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldReceive('refund')->once()->andReturn(new RefundResult(RefundResult::PENDING)));
        app(PagamentoService::class)->handleWebhook(new WebhookNotification(
            provider: 'eupago', eventId: 'evt-late', type: WebhookNotification::SUCCEEDED,
            reservationId: $reservation->id, transactionReference: '777', amount: 838.0,
        ));

        $this->assertSame(['completed'], Payment::query()->where('reservations_id', $reservation->id)->whereIn('type', ['payment', 'deposit'])->pluck('status')->unique()->values()->all());
        $this->assertSame('777', Payment::query()->where('reservations_id', $reservation->id)->where('type', 'payment')->value('transaction_reference'));
        $this->assertDatabaseHas('payments', ['reservations_id' => $reservation->id, 'type' => 'refund', 'amount' => 838]);
        $this->assertSame('cancelled', $reservation->fresh()->status);
        $this->assertSame(0, Bill::query()->where('reservations_id', $reservation->id)->count());
    }

    public function test_stripe_canceled_hold_is_flagged_as_lost(): void
    {
        Event::fake([DepositHoldLost::class]);
        $reservation = $this->reservation('confirmed', startsInDays: 2);
        $this->paidByCard($reservation);

        app(PagamentoService::class)->handleWebhook(new WebhookNotification(
            provider: 'stripe', eventId: 'evt_cancel', type: WebhookNotification::CANCELED,
            reservationId: $reservation->id, transactionReference: 'pi_hold',
        ));

        $this->assertSame('failed', Payment::query()->where('type', 'deposit')->value('status'));
        Event::assertDispatched(DepositHoldLost::class);
    }
}
