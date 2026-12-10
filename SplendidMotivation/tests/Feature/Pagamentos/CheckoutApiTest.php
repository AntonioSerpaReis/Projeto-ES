<?php

namespace Tests\Feature\Pagamentos;

use App\Events\Reservas\ReservationCreated;
use App\Models\CartItem;
use App\Models\Delivery;
use App\Models\Equipment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * GET/POST /api/v1/checkout (pagamentosopenapi_1.yaml).
 */
class CheckoutApiTest extends TestCase
{
    use RefreshDatabase;

    private const SUMMARY_FIELDS = ['subtotal', 'delivery_fee', 'deposit_amount', 'tax_rate', 'vat_amount', 'total_amount'];

    private const RESERVATION_FIELDS = [
        'id', 'reference', 'user_id', 'total_amount', 'status', 'delivery_method', 'pickup_datetime',
        'delivery_address', 'created_at', 'updated_at', 'items',
    ];

    private function day(int $offset): string
    {
        return now()->addDays($offset)->toDateString();
    }

    /** Carrinho com 2 × equipamento a 100 €/dia, caução 50, durante 3 dias. */
    private function userWithCart(int $stock = 3): array
    {
        $user = User::factory()->create(['nif' => '123456789', 'phone' => '+351912345678']);
        $equipment = Equipment::factory()->create([
            'name' => 'Coluna Line Array 2000W', 'daily_rate' => 100, 'security_deposit' => 50, 'stock_total' => $stock,
        ]);
        CartItem::factory()->create([
            'user_id' => $user->id, 'equipment_id' => $equipment->id, 'quantity' => 2,
            'start_date' => $this->day(10), 'end_date' => $this->day(12),
        ]);

        return [$user, $equipment];
    }

    private function pickupPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'contact_details' => [
                'name' => 'João Silva',
                'email' => 'joao.silva@exemplo.pt',
                'phone' => '+351 912 345 670',
                'nif' => '501 964 843',
            ],
            'delivery_method' => 'pickup',
            'pickup_datetime' => now()->addDays(10)->setTime(10, 0)->toIso8601String(),
            'payment_method' => 'credit_card',
            'terms_accepted' => true,
            'deposit_authorized' => true,
        ], $overrides);
    }

    private function deliveryPayload(): array
    {
        $payload = $this->pickupPayload([
            'delivery_method' => 'delivery',
            'delivery' => [
                'address' => 'Parque Urbano de Ponta Delgada',
                'postal_code' => '9500-000',
                'city' => 'Ponta Delgada',
                'latitude' => 37.7412,
                'longitude' => -25.6756,
                'scheduled_at' => now()->addDays(10)->setTime(9, 0)->toIso8601String(),
                'notes' => 'Entrada pelo portão norte.',
            ],
        ]);
        unset($payload['pickup_datetime']);

        return $payload;
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/checkout')->assertUnauthorized();
        $this->postJson('/api/v1/checkout', [])->assertUnauthorized();
    }

    // ---------- GET /checkout ----------

    public function test_summary_with_and_without_delivery(): void
    {
        [$user] = $this->userWithCart();

        $pickup = $this->actingAs($user)->getJson('/api/v1/checkout')->assertOk();
        $pickup->assertJsonStructure(array_merge(['items' => [['id', 'equipment_name', 'daily_rate']]], self::SUMMARY_FIELDS));
        $this->assertEquals(600.0, $pickup->json('subtotal'));
        $this->assertEquals(838.0, $pickup->json('total_amount'));

        // Entrega: +30 € com IVA → IVA 23 % de 630 = 144,90; total 600 + 30 + 144,90 + 100 = 874,90
        $delivery = $this->actingAs($user)->getJson('/api/v1/checkout?delivery_method=delivery')->assertOk();
        $this->assertEquals(30.0, $delivery->json('delivery_fee'));
        $this->assertEquals(144.9, $delivery->json('vat_amount'));
        $this->assertEquals(874.9, $delivery->json('total_amount'));

        $this->actingAs($user)->getJson('/api/v1/checkout?delivery_method=drone')
            ->assertUnprocessable()->assertJsonValidationErrors('delivery_method');
    }

    public function test_summary_fails_with_empty_cart_or_missing_stock(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/v1/checkout')
            ->assertUnprocessable()->assertJsonValidationErrors('cart');

        [$user, $equipment] = $this->userWithCart(stock: 2);
        $other = Reservation::factory()->create(['status' => 'confirmed', 'expires_at' => null]);
        ReservationItem::factory()->create([
            'reservation_id' => $other->id, 'equipment_id' => $equipment->id, 'quantity' => 1,
            'start_date' => $this->day(11), 'end_date' => $this->day(12),
        ]);

        $this->actingAs($user)->getJson('/api/v1/checkout')
            ->assertUnprocessable()->assertJsonValidationErrors('items');
    }

    // ---------- POST /checkout ----------

    public function test_creates_pending_reservation_from_cart(): void
    {
        Event::fake([ReservationCreated::class]);
        [$user, $equipment] = $this->userWithCart();

        $response = $this->actingAs($user)->postJson('/api/v1/checkout', $this->pickupPayload())->assertCreated();

        $response->assertJsonStructure([
            'message', 'reservation' => array_merge(self::RESERVATION_FIELDS, ['items' => [['id', 'equipment_id', 'equipment_name', 'price_per_day']]]),
            'financial_summary' => self::SUMMARY_FIELDS, 'next_step',
        ])
            ->assertJsonPath('message', 'Reserva criada com sucesso. Prossiga para o pagamento.')
            ->assertJsonPath('reservation.status', 'pending')
            ->assertJsonPath('reservation.delivery_method', 'pickup')
            ->assertJsonPath('reservation.items.0.equipment_name', 'Coluna Line Array 2000W')
            ->assertJsonPath('next_step', 'payment');
        $this->assertEquals(838.0, $response->json('reservation.total_amount'));
        $this->assertEquals(100.0, $response->json('financial_summary.deposit_amount'));

        $reservation = Reservation::query()->findOrFail($response->json('reservation.id'));
        $this->assertTrue($reservation->expires_at->between(now()->addMinutes(14), now()->addMinutes(16)));
        $this->assertDatabaseHas('reservation_items', [
            'reservation_id' => $reservation->id, 'equipment_id' => $equipment->id, 'quantity' => 2, 'price_per_day' => 100,
        ]);
        $this->assertSame(0, CartItem::query()->where('user_id', $user->id)->count());

        // NIF e telemóvel normalizados e guardados no perfil.
        $user->refresh();
        $this->assertSame('501964843', $user->nif);
        $this->assertSame('+351912345670', $user->phone);

        Event::assertDispatched(ReservationCreated::class, fn ($e) => $e->reservation->id === $reservation->id);
    }

    public function test_price_is_frozen_at_checkout(): void
    {
        [$user, $equipment] = $this->userWithCart();

        $id = $this->actingAs($user)->postJson('/api/v1/checkout', $this->pickupPayload())->assertCreated()->json('reservation.id');
        $equipment->update(['daily_rate' => 999]);

        $this->assertEquals(100.0, (float) ReservationItem::query()->where('reservation_id', $id)->value('price_per_day'));
    }

    public function test_delivery_creates_delivery_with_staff_and_fee(): void
    {
        [$user] = $this->userWithCart();
        $busy = User::factory()->staff()->create();
        $free = User::factory()->staff()->create();
        Delivery::factory()->create([
            'staff_id' => $busy->id, 'is_delivered' => false, 'scheduled_at' => now()->addDays(10)->setTime(15, 0),
        ]);

        $response = $this->actingAs($user)->postJson('/api/v1/checkout', $this->deliveryPayload())->assertCreated();

        $response->assertJsonPath('reservation.delivery_method', 'delivery')
            ->assertJsonPath('reservation.pickup_datetime', null)
            ->assertJsonPath('reservation.delivery_address', 'Parque Urbano de Ponta Delgada, 9500-000 Ponta Delgada');
        $this->assertEquals(30.0, $response->json('financial_summary.delivery_fee'));
        $this->assertEquals(874.9, $response->json('reservation.total_amount'));

        $this->assertDatabaseHas('deliveries', [
            'reservations_id' => $response->json('reservation.id'),
            'type' => 'delivery',
            'staff_id' => $free->id, // o que tem menos entregas nesse dia
            'delivery_fee' => 30,
            'city' => 'Ponta Delgada',
        ]);
        // sem hora de recolha, só a entrega
        $this->assertSame(1, Delivery::query()->where('reservations_id', $response->json('reservation.id'))->count());
    }

    public function test_delivery_with_collection_creates_both_stops(): void
    {
        [$user] = $this->userWithCart();
        User::factory()->staff()->create();
        $payload = $this->deliveryPayload();
        $payload['delivery']['collection_scheduled_at'] = now()->addDays(13)->setTime(10, 0)->toIso8601String();

        $response = $this->actingAs($user)->postJson('/api/v1/checkout', $payload)->assertCreated();
        $id = $response->json('reservation.id');

        $this->assertEquals(30.0, $response->json('financial_summary.delivery_fee')); // a recolha não paga taxa
        $this->assertDatabaseHas('deliveries', ['reservations_id' => $id, 'type' => 'delivery', 'delivery_fee' => 30]);
        $this->assertDatabaseHas('deliveries', [
            'reservations_id' => $id,
            'type' => 'collection',
            'delivery_fee' => 0,
            'address' => 'Parque Urbano de Ponta Delgada',
            'latitude' => 37.7412,
            'scheduled_at' => now()->addDays(13)->setTime(10, 0)->toDateTimeString(),
        ]);
    }

    public function test_collection_must_be_after_the_delivery(): void
    {
        [$user] = $this->userWithCart();
        $payload = $this->deliveryPayload();
        $payload['delivery']['collection_scheduled_at'] = now()->addDays(9)->toIso8601String();

        $this->actingAs($user)->postJson('/api/v1/checkout', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('delivery.collection_scheduled_at');
    }

    public function test_pickup_must_be_on_the_start_day_or_up_to_two_days_before(): void
    {
        config(['pagamentos.checkout.pickup_days_before' => 2]);
        $at = fn (int $day) => Carbon::parse($this->day($day).' 10:00', 'Atlantic/Azores')->utc()->toIso8601String();

        [$user] = $this->userWithCart();

        // 3 dias antes do início (dia 10) e depois do início: recusados, sem criar reserva.
        foreach ([7, 11] as $day) {
            $this->actingAs($user)->postJson('/api/v1/checkout', $this->pickupPayload(['pickup_datetime' => $at($day)]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('pickup_datetime');
        }
        $this->assertSame(0, Reservation::query()->where('user_id', $user->id)->count());

        // 2 dias antes: aceite (o próprio dia de início já é testado nos outros testes).
        $this->actingAs($user)->postJson('/api/v1/checkout', $this->pickupPayload(['pickup_datetime' => $at(8)]))
            ->assertCreated();
    }

    public function test_validates_payload(): void
    {
        [$user] = $this->userWithCart();

        $this->actingAs($user)->postJson('/api/v1/checkout', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact_details', 'delivery_method', 'payment_method', 'terms_accepted', 'deposit_authorized']);

        $this->actingAs($user)->postJson('/api/v1/checkout', $this->pickupPayload([
            'contact_details' => ['nif' => '123456780', 'email' => 'nope', 'phone' => '123'],
            'pickup_datetime' => null,
            'payment_method' => 'paypal',
            'terms_accepted' => false,
            'deposit_authorized' => false,
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'contact_details.nif', 'contact_details.email', 'contact_details.phone', 'pickup_datetime',
            'payment_method', 'terms_accepted', 'deposit_authorized',
        ]);

        $payload = $this->deliveryPayload();
        unset($payload['delivery']);
        $this->actingAs($user)->postJson('/api/v1/checkout', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['delivery', 'delivery.address', 'delivery.latitude', 'delivery.scheduled_at']);

        $this->assertSame(0, Reservation::query()->count());
    }

    public function test_nif_or_phone_of_another_account_is_rejected(): void
    {
        [$user] = $this->userWithCart();
        User::factory()->create(['nif' => '501964843']);

        $this->actingAs($user)->postJson('/api/v1/checkout', $this->pickupPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact_details.nif');
    }

    public function test_empty_cart_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/checkout', $this->pickupPayload())
            ->assertUnprocessable()->assertJsonValidationErrors('cart');
    }

    public function test_no_double_booking_between_two_clients(): void
    {
        [$first, $equipment] = $this->userWithCart(stock: 2);
        $second = User::factory()->create();
        CartItem::factory()->create([
            'user_id' => $second->id, 'equipment_id' => $equipment->id, 'quantity' => 1,
            'start_date' => $this->day(12), 'end_date' => $this->day(14),
        ]);

        $this->actingAs($first)->postJson('/api/v1/checkout', $this->pickupPayload())->assertCreated();

        // O primeiro bloqueou as 2 unidades (reserva pending dentro dos 15 min).
        $this->actingAs($second)->postJson('/api/v1/checkout', $this->pickupPayload([
            'contact_details' => ['nif' => '123456789', 'phone' => '+351912345679'],
        ]))->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertSame(1, Reservation::query()->count());
        $this->assertSame(1, CartItem::query()->where('user_id', $second->id)->count());
    }

    public function test_stock_is_freed_when_the_hold_expires(): void
    {
        [$first, $equipment] = $this->userWithCart(stock: 2);
        $this->actingAs($first)->postJson('/api/v1/checkout', $this->pickupPayload())->assertCreated();

        $second = User::factory()->create();
        CartItem::factory()->create([
            'user_id' => $second->id, 'equipment_id' => $equipment->id, 'quantity' => 2,
            'start_date' => $this->day(10), 'end_date' => $this->day(13),
        ]);

        $this->travel(16)->minutes();

        $this->actingAs($second)->getJson('/api/v1/checkout')->assertOk();
    }

    public function test_delivery_and_collection_must_fit_the_rental_dates_and_shop_hours(): void
    {
        [$user] = $this->userWithCart(); // aluguer do dia 10 ao dia 12
        User::factory()->staff()->create();
        $tz = config('app.display_timezone');
        $at = fn (int $day, string $time) => Carbon::parse($this->day($day).' '.$time, $tz)->toIso8601String();

        $cases = [
            'entrega depois do início' => ['scheduled_at', $at(11, '09:00'), null],
            'entrega dois dias antes' => ['scheduled_at', $at(8, '16:00'), null],
            'entrega de madrugada' => ['scheduled_at', $at(10, '03:00'), null],
            'recolha um mês depois' => ['collection_scheduled_at', $at(10, '09:00'), $at(40, '10:00')],
            'recolha antes do fim' => ['collection_scheduled_at', $at(10, '09:00'), $at(11, '10:00')],
        ];

        foreach ($cases as [$field, $delivery, $collection]) {
            $payload = $this->deliveryPayload();
            $payload['delivery']['scheduled_at'] = $field === 'scheduled_at' ? $delivery : $at(10, '09:00');
            $payload['delivery']['collection_scheduled_at'] = $collection;

            $this->actingAs($user)->postJson('/api/v1/checkout', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors("delivery.{$field}");
        }

        $payload = $this->deliveryPayload();
        $payload['delivery']['scheduled_at'] = $at(9, '16:00'); // véspera, 16:00
        $payload['delivery']['collection_scheduled_at'] = $at(13, '10:00'); // dia seguinte ao fim
        $this->actingAs($user)->postJson('/api/v1/checkout', $payload)->assertCreated();
        $this->assertSame(0, Reservation::query()->where('status', 'cancelled')->count());
    }
}
