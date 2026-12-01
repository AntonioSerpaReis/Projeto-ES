<?php

namespace Tests\Feature\Pagamentos;

use App\Events\Pagamentos\PaymentFailed;
use App\Models\Bill;
use App\Models\Equipment;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * POST /api/v1/pagamentos/webhooks/stripe e /eupago: assinatura, idempotência e confirmação da reserva.
 * Usa os gateways reais (só a verificação da assinatura; não há pedidos à rede).
 */
class WebhooksTest extends TestCase
{
    use RefreshDatabase;

    private const STRIPE_SECRET = 'whsec_test_secret';

    private const EUPAGO_SECRET = '0123456789abcdef0123456789abcdef'; // 32 bytes (AES-256)

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pagamentos.stripe.webhook_secret' => self::STRIPE_SECRET,
            'pagamentos.eupago.webhook_secret' => self::EUPAGO_SECRET,
        ]);
    }

    /** Reserva pending (total 838 = aluguer 738 + caução 100) com os pagamentos pending do meio indicado. */
    private function reservationAwaiting(string $method, string $reference, int $stock = 5): Reservation
    {
        $equipment = Equipment::factory()->create(['daily_rate' => 100, 'security_deposit' => 50, 'stock_total' => $stock]);
        $reservation = Reservation::factory()->create([
            'user_id' => User::factory()->create()->id,
            'status' => 'pending', 'total_amount' => 838, 'delivery_method' => 'pickup', 'expires_at' => now()->addMinutes(10),
        ]);
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id, 'equipment_id' => $equipment->id, 'quantity' => 2, 'price_per_day' => 100,
            'start_date' => now()->addDays(10)->toDateString(), 'end_date' => now()->addDays(13)->toDateString(),
        ]);

        foreach (['payment' => 738, 'deposit' => 100] as $type => $amount) {
            Payment::factory()->create([
                'reservations_id' => $reservation->id, 'type' => $type, 'amount' => $amount, 'status' => 'pending',
                'payment_method' => $method,
                'transaction_reference' => $method === 'credit_card' ? "{$reference}_{$type}" : $reference,
            ]);
        }

        return $reservation;
    }

    private function stripeEvent(string $id, string $type, string $intentId, int $reservationId, int $amountCents): string
    {
        return json_encode([
            'id' => $id,
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => [
                'id' => $intentId,
                'object' => 'payment_intent',
                'amount' => $amountCents,
                'amount_capturable' => $type === 'payment_intent.amount_capturable_updated' ? $amountCents : 0,
                'metadata' => ['reservation_id' => (string) $reservationId],
            ]],
        ]);
    }

    private function postStripe(string $payload, ?string $secret = self::STRIPE_SECRET, ?int $timestamp = null)
    {
        $timestamp ??= time();
        $headers = ['CONTENT_TYPE' => 'application/json'];

        if ($secret !== null) {
            $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
            $headers['HTTP_STRIPE_SIGNATURE'] = "t={$timestamp},v1={$signature}";
        }

        return $this->call('POST', '/api/v1/pagamentos/webhooks/stripe', [], [], [], $headers, $payload);
    }

    private function eupagoPayload(int $reservationId, string $status = 'Paid', float $amount = 838.0, int $trid = 555): string
    {
        return json_encode([
            'transaction' => [
                'identifier' => "RES-{$reservationId}",
                'trid' => $trid,
                'reference' => 123456789,
                'entity' => 12345,
                'method' => 'Mbway',
                'amount' => ['value' => $amount, 'currency' => 'EUR'],
                'status' => $status,
                'date' => now()->toIso8601String(),
            ],
            'channel' => ['name' => 'demo'],
        ]);
    }

    private function postEupago(string $payload, ?string $secret = self::EUPAGO_SECRET, array $extraHeaders = [])
    {
        $headers = array_merge(['CONTENT_TYPE' => 'application/json'], $extraHeaders);

        if ($secret !== null) {
            $headers['HTTP_X_SIGNATURE'] = base64_encode(hash_hmac('sha256', $payload, $secret, true));
        }

        return $this->call('POST', '/api/v1/pagamentos/webhooks/eupago', [], [], [], $headers, $payload);
    }

    // ---------- Stripe ----------

    public function test_stripe_confirms_when_payment_and_deposit_are_done(): void
    {
        $reservation = $this->reservationAwaiting('credit_card', 'pi');

        $this->postStripe($this->stripeEvent('evt_1', 'payment_intent.succeeded', 'pi_payment', $reservation->id, 73800))
            ->assertOk()->assertJsonPath('received', true);

        // Falta a caução: ainda não está confirmada.
        $this->assertSame('pending', $reservation->fresh()->status);

        $this->postStripe($this->stripeEvent('evt_2', 'payment_intent.amount_capturable_updated', 'pi_deposit', $reservation->id, 10000))
            ->assertOk();

        $this->assertSame('confirmed', $reservation->fresh()->status);
        $this->assertSame(['completed'], Payment::query()->pluck('status')->unique()->values()->all());
        $this->assertSame(1, Bill::query()->where('reservations_id', $reservation->id)->count());
    }

    public function test_stripe_duplicate_events_are_applied_once(): void
    {
        $reservation = $this->reservationAwaiting('credit_card', 'pi');
        $payload = $this->stripeEvent('evt_dup', 'payment_intent.succeeded', 'pi_payment', $reservation->id, 73800);

        $this->postStripe($payload)->assertOk()->assertJsonPath('duplicate', false);
        $this->postStripe($payload)->assertOk()->assertJsonPath('duplicate', true);

        $this->assertSame(1, PaymentWebhookEvent::query()->where('event_id', 'evt_dup')->count());
    }

    public function test_stripe_rejects_bad_missing_or_old_signatures(): void
    {
        $reservation = $this->reservationAwaiting('credit_card', 'pi');
        $payload = $this->stripeEvent('evt_x', 'payment_intent.succeeded', 'pi_payment', $reservation->id, 73800);

        $this->postStripe($payload, 'whsec_wrong')->assertStatus(400);
        $this->postStripe($payload, null)->assertStatus(400);
        $this->postStripe($payload, self::STRIPE_SECRET, time() - 3600)->assertStatus(400);

        $this->assertSame(['pending'], Payment::query()->pluck('status')->unique()->values()->all());
        $this->assertSame(0, PaymentWebhookEvent::query()->count());
    }

    public function test_stripe_without_secret_configured_refuses_everything(): void
    {
        config(['pagamentos.stripe.webhook_secret' => null]);
        $reservation = $this->reservationAwaiting('credit_card', 'pi');

        $this->postStripe($this->stripeEvent('evt_y', 'payment_intent.succeeded', 'pi_payment', $reservation->id, 73800))
            ->assertStatus(503);

        $this->assertSame('pending', $reservation->fresh()->status);
    }

    public function test_stripe_failure_marks_pending_payments_failed(): void
    {
        Event::fake([PaymentFailed::class]);
        $reservation = $this->reservationAwaiting('credit_card', 'pi');

        $this->postStripe($this->stripeEvent('evt_f', 'payment_intent.payment_failed', 'pi_payment', $reservation->id, 73800))
            ->assertOk();

        $this->assertSame('failed', Payment::query()->where('type', 'payment')->value('status'));
        Event::assertDispatched(PaymentFailed::class);
    }

    public function test_stripe_ignores_unrelated_events(): void
    {
        $this->postStripe(json_encode(['id' => 'evt_c', 'object' => 'event', 'type' => 'customer.created', 'data' => ['object' => ['id' => 'cus_1']]]))
            ->assertOk();
    }

    // ---------- Eupago ----------

    public function test_eupago_paid_confirms_reservation(): void
    {
        $reservation = $this->reservationAwaiting('mbway', 'MBW-1');

        $this->postEupago($this->eupagoPayload($reservation->id))->assertOk()->assertJsonPath('duplicate', false);

        $this->assertSame('confirmed', $reservation->fresh()->status);
        $this->assertSame(['completed'], Payment::query()->pluck('status')->unique()->values()->all());
        $this->assertSame(1, Bill::query()->where('reservations_id', $reservation->id)->count());

        // Reenvio do Eupago: sem efeitos.
        $this->postEupago($this->eupagoPayload($reservation->id))->assertOk()->assertJsonPath('duplicate', true);
        $this->assertSame(1, Bill::query()->count());
    }

    public function test_eupago_encrypted_webhook(): void
    {
        $reservation = $this->reservationAwaiting('reference', '123456789');
        $iv = random_bytes(16);
        $encrypted = openssl_encrypt($this->eupagoPayload($reservation->id), 'aes-256-cbc', self::EUPAGO_SECRET, OPENSSL_RAW_DATA, $iv);
        $payload = json_encode(['data' => base64_encode($encrypted)]);

        $this->postEupago($payload, self::EUPAGO_SECRET, ['HTTP_X_INITIALIZATION_VECTOR' => base64_encode($iv)])->assertOk();

        $this->assertSame('confirmed', $reservation->fresh()->status);
    }

    public function test_eupago_rejects_invalid_signature(): void
    {
        $reservation = $this->reservationAwaiting('mbway', 'MBW-1');

        $this->postEupago($this->eupagoPayload($reservation->id), 'outra-chave')->assertStatus(400);
        $this->postEupago($this->eupagoPayload($reservation->id), null)->assertStatus(400);

        $this->assertSame('pending', $reservation->fresh()->status);
    }

    public function test_eupago_amount_lower_than_expected_does_not_confirm(): void
    {
        $reservation = $this->reservationAwaiting('mbway', 'MBW-1');

        $this->postEupago($this->eupagoPayload($reservation->id, amount: 10.0))->assertOk();

        $this->assertSame('pending', $reservation->fresh()->status);
        $this->assertSame(['pending'], Payment::query()->pluck('status')->unique()->values()->all());
    }

    public function test_eupago_expired_marks_payments_failed(): void
    {
        Event::fake([PaymentFailed::class]);
        $reservation = $this->reservationAwaiting('reference', '123456789');

        $this->postEupago($this->eupagoPayload($reservation->id, 'Expired'))->assertOk();

        $this->assertSame(['failed'], Payment::query()->pluck('status')->unique()->values()->all());
        $this->assertSame('pending', $reservation->fresh()->status);
        Event::assertDispatched(PaymentFailed::class);
    }

    public function test_late_payment_without_stock_cancels_and_refunds(): void
    {
        $reservation = $this->reservationAwaiting('reference', '123456789', stock: 2);
        $reservation->update(['expires_at' => now()->subHour()]);

        // Entretanto outro cliente ficou com as unidades.
        $other = Reservation::factory()->create(['status' => 'confirmed', 'expires_at' => null]);
        ReservationItem::factory()->create([
            'reservation_id' => $other->id, 'equipment_id' => $reservation->items()->value('equipment_id'), 'quantity' => 2,
            'start_date' => now()->addDays(11)->toDateString(), 'end_date' => now()->addDays(12)->toDateString(),
        ]);

        $this->postEupago($this->eupagoPayload($reservation->id))->assertOk();

        $this->assertSame('cancelled', $reservation->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'reservations_id' => $reservation->id, 'type' => 'refund', 'amount' => 838, 'status' => 'pending',
        ]);
    }

    public function test_late_payment_with_stock_still_confirms(): void
    {
        $reservation = $this->reservationAwaiting('reference', '123456789');
        $reservation->update(['expires_at' => now()->subHour()]);

        $this->postEupago($this->eupagoPayload($reservation->id))->assertOk();

        $this->assertSame('confirmed', $reservation->fresh()->status);
    }
}
