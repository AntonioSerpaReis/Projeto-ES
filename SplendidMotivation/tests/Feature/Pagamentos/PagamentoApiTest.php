<?php

namespace Tests\Feature\Pagamentos;

use App\Contracts\PaymentGateway;
use App\Events\Pagamentos\PaymentConfirmed;
use App\Events\Pagamentos\PaymentFailed;
use App\Events\Reservas\ReservationConfirmed;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Models\Bill;
use App\Models\Equipment;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * POST /api/v1/checkout/pagamento e GET /api/v1/checkout/sucesso/{id} (pagamentosopenapi_1.yaml).
 * O gateway (Stripe/Eupago) é sempre mockado.
 */
class PagamentoApiTest extends TestCase
{
    use RefreshDatabase;

    private const PAYMENT_FIELDS = [
        'id', 'reservations_id', 'type', 'amount', 'status', 'payment_method', 'card_brand', 'card_last4', 'transaction_reference', 'created_at', 'updated_at',
    ];

    /**
     * Reserva pending de 2 × 100 €/dia, 3 dias, caução 50/un.: subtotal 600, IVA 138, caução 100,
     * total 838 → aluguer 738 + caução 100.
     */
    private function pendingReservation(?User $user = null, array $attributes = []): Reservation
    {
        $equipment = Equipment::factory()->create(['daily_rate' => 100, 'security_deposit' => 50, 'stock_total' => 5]);
        $reservation = Reservation::factory()->create(array_merge([
            'user_id' => ($user ?? User::factory()->create())->id,
            'status' => 'pending',
            'total_amount' => 838,
            'delivery_method' => 'pickup',
            'delivery_address' => null,
            'expires_at' => now()->addMinutes(10),
        ], $attributes));
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id, 'equipment_id' => $equipment->id, 'quantity' => 2, 'price_per_day' => 100,
            'start_date' => now()->addDays(10)->toDateString(), 'end_date' => now()->addDays(12)->toDateString(),
        ]);

        return $reservation;
    }

    private function gatewayReturns(PaymentResult|PaymentGatewayException $result, ?callable $assertCharge = null): void
    {
        $this->mock(PaymentGateway::class, function (MockInterface $mock) use ($result, $assertCharge) {
            $expectation = $mock->shouldReceive('charge')->once()
                ->withArgs(fn (PaymentCharge $charge) => $assertCharge === null || $assertCharge($charge) !== false);

            $result instanceof PaymentGatewayException ? $expectation->andThrow($result) : $expectation->andReturn($result);
        });
    }

    private function gatewayNotCalled(): void
    {
        $this->mock(PaymentGateway::class, fn (MockInterface $mock) => $mock->shouldNotReceive('charge'));
    }

    public function test_requires_authentication(): void
    {
        $this->postJson('/api/v1/checkout/pagamento', [])->assertUnauthorized();
        $this->getJson('/api/v1/checkout/sucesso/1')->assertUnauthorized();
    }

    // ---------- POST /checkout/pagamento ----------

    public function test_card_payment_confirms_reservation_and_issues_invoice(): void
    {
        Event::fake([ReservationConfirmed::class, PaymentFailed::class]);
        $user = User::factory()->create(['email' => 'joao@exemplo.pt']);
        $reservation = $this->pendingReservation($user);

        $this->gatewayReturns(
            new PaymentResult(PaymentResult::COMPLETED, 'pi_payment', 'pi_deposit', cardBrand: 'visa', cardLast4: '4242'),
            fn (PaymentCharge $c) => $c->method === 'credit_card'
                && $c->amount === 738.0 && $c->deposit === 100.0
                && $c->cardToken === 'pm_card_visa'
                && $c->reservationId === $reservation->id
                && $c->customerEmail === 'joao@exemplo.pt'
                && str_starts_with($c->idempotencyKey, 'pagamento-'),
        );

        $response = $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'credit_card', 'card_token' => 'pm_card_visa',
        ])->assertOk();

        $response->assertJsonPath('message', 'Pagamento processado com sucesso.')
            ->assertJsonPath('payments.0.card_last4', '4242')
            ->assertJsonStructure(['message', 'payments' => [self::PAYMENT_FIELDS], 'multibanco'])
            ->assertJsonCount(2, 'payments')
            ->assertJsonPath('multibanco', null);

        $this->assertDatabaseHas('payments', ['reservations_id' => $reservation->id, 'type' => 'payment', 'amount' => 738, 'status' => 'completed', 'transaction_reference' => 'pi_payment', 'card_brand' => 'visa', 'card_last4' => '4242']);
        $this->assertDatabaseHas('payments', ['reservations_id' => $reservation->id, 'type' => 'deposit', 'amount' => 100, 'status' => 'completed', 'transaction_reference' => 'pi_deposit', 'card_brand' => 'visa', 'card_last4' => '4242']);
        $this->assertNotNull(Payment::query()->where('reservations_id', $reservation->id)->where('type', 'deposit')->value('terms_accepted_at'));

        // payment.confirmed → a Reservas API confirma a reserva (listener real).
        $this->assertSame('confirmed', $reservation->fresh()->status);
        $this->assertNull($reservation->fresh()->expires_at);
        Event::assertDispatched(ReservationConfirmed::class);
        Event::assertNotDispatched(PaymentFailed::class);

        // Fatura: base 600, IVA 138, total 738 (a caução não é faturada).
        $bill = Bill::query()->where('reservations_id', $reservation->id)->sole();
        $this->assertSame('paid', $bill->status);
        $this->assertEquals(600.0, (float) $bill->subtotal);
        $this->assertEquals(138.0, (float) $bill->tax_amount);
        $this->assertEquals(738.0, (float) $bill->total_amount);
        $this->assertMatchesRegularExpression('/^FT \d{4}\/\d{6}$/', $bill->invoice_number);
    }

    public function test_declined_card_returns_402_and_keeps_reservation_pending(): void
    {
        Event::fake([PaymentFailed::class, PaymentConfirmed::class]);
        $user = User::factory()->create();
        $reservation = $this->pendingReservation($user);
        $this->gatewayReturns(PaymentResult::failed('O cartão não tem saldo suficiente.', 'pi_declined'));

        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'credit_card', 'card_token' => 'tok_chargeDeclined',
        ])->assertStatus(402)
            ->assertJsonPath('message', 'O cartão não tem saldo suficiente.')
            ->assertJsonPath('payments.0.status', 'failed');

        $this->assertSame('pending', $reservation->fresh()->status);
        $this->assertSame(0, Bill::query()->count());
        Event::assertDispatched(PaymentFailed::class, fn ($e) => $e->reservationId === $reservation->id);
        Event::assertNotDispatched(PaymentConfirmed::class);
    }

    public function test_can_retry_after_a_declined_card(): void
    {
        $user = User::factory()->create();
        $reservation = $this->pendingReservation($user);
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'payment', 'status' => 'failed', 'payment_method' => 'credit_card']);
        $this->gatewayReturns(new PaymentResult(PaymentResult::COMPLETED, 'pi_ok', 'pi_dep'));

        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'credit_card', 'card_token' => 'pm_card_visa',
        ])->assertOk();

        $this->assertSame('confirmed', $reservation->fresh()->status);
    }

    public function test_mbway_stays_pending_until_webhook(): void
    {
        Event::fake([PaymentConfirmed::class]);
        $user = User::factory()->create();
        $reservation = $this->pendingReservation($user);
        $this->gatewayReturns(
            new PaymentResult(PaymentResult::PENDING, 'MBW-123', 'MBW-123'),
            fn (PaymentCharge $c) => $c->method === 'mbway' && $c->mbwayPhone === '+351912345678',
        );

        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'mbway', 'mbway_phone' => '912 345 678',
        ])->assertOk()
            ->assertJsonPath('payments.0.status', 'pending')
            ->assertJsonPath('payments.0.transaction_reference', 'MBW-123');

        $this->assertSame('pending', $reservation->fresh()->status);
        Event::assertNotDispatched(PaymentConfirmed::class);
    }

    public function test_multibanco_reference_extends_the_hold(): void
    {
        $user = User::factory()->create();
        $reservation = $this->pendingReservation($user);
        $this->gatewayReturns(
            new PaymentResult(PaymentResult::PENDING, '123456789', '123456789', null, [
                'entity' => '12345', 'reference' => '123 456 789', 'amount' => 838.0,
            ]),
            fn (PaymentCharge $c) => $c->method === 'reference' && $c->referenceExpiresOn !== null,
        );

        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'reference',
        ])->assertOk()
            ->assertJsonPath('multibanco.entity', '12345')
            ->assertJsonPath('multibanco.reference', '123 456 789')
            ->assertJsonPath('multibanco.amount', 838);

        $this->assertTrue($reservation->fresh()->expires_at->gt(now()->addDay()));

        // Com a referência gerada, um novo pedido é recusado (evita pagar duas vezes).
        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'credit_card', 'card_token' => 'pm_card_visa',
        ])->assertUnprocessable()->assertJsonPath('message', 'Já foi gerada uma referência Multibanco para esta reserva.');
    }

    public function test_stale_mbway_request_can_be_retried(): void
    {
        $user = User::factory()->create();
        $reservation = $this->pendingReservation($user);
        $old = Payment::factory()->create([
            'reservations_id' => $reservation->id, 'type' => 'payment', 'status' => 'pending', 'payment_method' => 'mbway',
        ]);
        $old->forceFill(['created_at' => now()->subMinutes(6)])->save();
        $this->gatewayReturns(new PaymentResult(PaymentResult::PENDING, 'MBW-2', 'MBW-2'));

        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'mbway', 'mbway_phone' => '+351912345678',
        ])->assertOk();

        $this->assertSame('failed', $old->fresh()->status);
    }

    public function test_rejects_payment_in_progress(): void
    {
        $user = User::factory()->create();
        $reservation = $this->pendingReservation($user);
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'payment', 'status' => 'pending', 'payment_method' => 'mbway']);
        $this->gatewayNotCalled();

        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'mbway', 'mbway_phone' => '+351912345678',
        ])->assertUnprocessable()->assertJsonPath('message', 'Já há um pagamento em curso para esta reserva.');
    }

    public function test_rejects_paid_cancelled_or_expired_reservations(): void
    {
        $user = User::factory()->create();
        $this->gatewayNotCalled();

        $cases = [
            'Esta reserva já está paga.' => ['status' => 'confirmed', 'expires_at' => null],
            'Esta reserva foi cancelada.' => ['status' => 'cancelled', 'expires_at' => null],
            'O tempo para pagar esta reserva expirou. Faça o checkout de novo.' => ['status' => 'pending', 'expires_at' => now()->subMinute()],
        ];

        foreach ($cases as $message => $attributes) {
            $reservation = $this->pendingReservation($user, $attributes);

            $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
                'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'credit_card', 'card_token' => 'pm_card_visa',
            ])->assertUnprocessable()->assertJsonPath('message', $message);
        }

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_other_users_or_missing_reservation_is_404(): void
    {
        $this->gatewayNotCalled();
        $reservation = $this->pendingReservation();
        $user = User::factory()->create();

        foreach ([$reservation->id, 999999] as $id) {
            $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
                'reservations_id' => $id, 'deposit_terms_accepted' => true, 'payment_method' => 'reference',
            ])->assertNotFound()->assertJsonPath('message', 'Reserva não encontrada.');
        }
    }

    public function test_validates_payload(): void
    {
        $user = User::factory()->create();
        $reservation = $this->pendingReservation($user);
        $this->gatewayNotCalled();

        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['reservations_id', 'payment_method', 'deposit_terms_accepted']);

        // Sem autorizar a cobrança de danos e do atraso até ao valor da caução.
        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'payment_method' => 'credit_card', 'card_token' => 'pm_card_visa', 'deposit_terms_accepted' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('deposit_terms_accepted');

        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'credit_card',
        ])->assertUnprocessable()->assertJsonValidationErrors('card_token');

        // Nunca aceitar dados do cartão em claro.
        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'credit_card', 'card_token' => '4242424242424242',
        ])->assertUnprocessable()->assertJsonValidationErrors('card_token');

        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'mbway', 'mbway_phone' => '12',
        ])->assertUnprocessable()->assertJsonValidationErrors('mbway_phone');
    }

    public function test_gateway_down_returns_503_and_marks_attempt_failed(): void
    {
        $user = User::factory()->create();
        $reservation = $this->pendingReservation($user);
        $this->gatewayReturns(new PaymentGatewayException('Stripe: timeout'));

        $this->actingAs($user)->postJson('/api/v1/checkout/pagamento', [
            'reservations_id' => $reservation->id, 'deposit_terms_accepted' => true, 'payment_method' => 'credit_card', 'card_token' => 'pm_card_visa',
        ])->assertStatus(503);

        $this->assertSame(['failed'], Payment::query()->pluck('status')->unique()->values()->all());
        $this->assertSame('pending', $reservation->fresh()->status);
    }

    // ---------- GET /checkout/sucesso/{id} ----------

    public function test_success_returns_receipt(): void
    {
        $user = User::factory()->create(['email' => 'joao@exemplo.pt']);
        $reservation = $this->pendingReservation($user, ['status' => 'confirmed', 'expires_at' => null]);
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'payment', 'amount' => 738, 'status' => 'completed', 'payment_method' => 'credit_card']);
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'deposit', 'amount' => 100, 'status' => 'completed', 'payment_method' => 'credit_card']);

        $response = $this->actingAs($user)->getJson("/api/v1/checkout/sucesso/{$reservation->id}")->assertOk();

        $response->assertJsonStructure([
            'order_reference', 'status_message', 'start_date', 'end_date', 'payment_method', 'deposit_amount', 'total_paid',
            'reservation' => ['id', 'reference', 'status', 'items'],
        ])
            ->assertJsonPath('order_reference', '#'.str_pad((string) $reservation->id, 4, '0', STR_PAD_LEFT))
            ->assertJsonPath('payment_method', 'credit_card')
            ->assertJsonPath('start_date', now()->addDays(10)->toDateString())
            ->assertJsonPath('end_date', now()->addDays(12)->toDateString())
            ->assertJsonPath('reservation.status', 'confirmed');
        $this->assertStringStartsWith('Reserva confirmada.', $response->json('status_message'));
        $this->assertStringNotContainsString('joao@exemplo.pt', $response->json('status_message'));
        $this->assertEquals(100.0, $response->json('deposit_amount'));
        $this->assertEquals(838.0, $response->json('total_paid'));
    }

    public function test_success_while_mbway_is_pending(): void
    {
        $user = User::factory()->create();
        $reservation = $this->pendingReservation($user);
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'payment', 'status' => 'pending', 'payment_method' => 'mbway']);

        $this->actingAs($user)->getJson("/api/v1/checkout/sucesso/{$reservation->id}")
            ->assertOk()
            ->assertJsonPath('status_message', 'Aceite o pagamento na app MB WAY para confirmar a reserva.')
            ->assertJsonPath('total_paid', 0);
    }

    public function test_success_is_403_for_others_and_404_when_missing(): void
    {
        $reservation = $this->pendingReservation();
        $user = User::factory()->create();

        $this->actingAs($user)->getJson("/api/v1/checkout/sucesso/{$reservation->id}")->assertForbidden();
        $this->actingAs($user)->getJson('/api/v1/checkout/sucesso/999999')->assertNotFound();
    }
}
