<?php

namespace Tests\Feature\Reservas;

use App\Events\Reservas\ReservationCancelled;
use App\Models\Bill;
use App\Models\Equipment;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * /api/v1/reservas, /reservas/{id}, /reservas/{id}/cancelar, /reservas/{id}/levantamento e
 * /reservas/{id}/fatura (reservasopenapi_1.yaml).
 */
class ReservasApiTest extends TestCase
{
    use RefreshDatabase;

    private const RESERVATION_FIELDS = [
        'id', 'reference', 'user_id', 'total_amount', 'status', 'delivery_method', 'pickup_datetime',
        'delivery_address', 'created_at', 'updated_at', 'items',
    ];

    private const ITEM_FIELDS = [
        'id', 'reservation_id', 'equipment_id', 'equipment_name', 'quantity', 'price_per_day',
        'start_date', 'end_date', 'created_at', 'updated_at',
    ];

    private function reservationFor(User $user, array $attributes = [], array $item = []): Reservation
    {
        $reservation = Reservation::factory()->create(array_merge([
            'user_id' => $user->id,
            'status' => 'confirmed',
            'delivery_method' => 'pickup',
            'pickup_datetime' => null,
            'delivery_address' => null,
            'expires_at' => null,
            'total_amount' => 500,
        ], $attributes));

        ReservationItem::factory()->create(array_merge([
            'reservation_id' => $reservation->id,
            'quantity' => 1,
            'price_per_day' => 150,
            'start_date' => now()->addDays(10)->toDateString(),
            'end_date' => now()->addDays(13)->toDateString(),
        ], $item));

        return $reservation;
    }

    // ---------- GET /reservas ----------

    public function test_lists_only_own_reservations_with_metrics(): void
    {
        $user = User::factory()->create();
        $equipment = Equipment::factory()->create(['name' => 'Coluna Line Array 2000W']);
        $this->reservationFor($user, ['status' => 'confirmed', 'total_amount' => 1000], ['equipment_id' => $equipment->id]);
        $this->reservationFor($user, ['status' => 'completed', 'total_amount' => 300]);
        $this->reservationFor($user, ['status' => 'cancelled', 'total_amount' => 999]);
        $this->reservationFor(User::factory()->create());

        $response = $this->actingAs($user)->getJson('/api/v1/reservas')->assertOk();

        $response->assertJsonPath('metrics.total_reservations', 3)
            ->assertJsonPath('metrics.active_or_scheduled', 1)
            // o JSON escreve 1300.0 como 1300: compara-se o valor, não o tipo
            ->assertJsonPath('metrics.total_invested', fn ($value) => (float) $value === 1300.0)
            ->assertJsonCount(3, 'reservations')
            ->assertJsonStructure(['metrics', 'reservations' => [array_merge(self::RESERVATION_FIELDS, ['items' => [self::ITEM_FIELDS]])]]);

        $this->assertContains('Coluna Line Array 2000W', collect($response->json('reservations'))->pluck('items.0.equipment_name'));
    }

    public function test_filters_by_status_search_and_period(): void
    {
        $user = User::factory()->create();
        $mesa = Equipment::factory()->create(['name' => 'Mesa de Mistura Digital']);
        $a = $this->reservationFor($user, ['status' => 'confirmed'], [
            'equipment_id' => $mesa->id, 'start_date' => '2026-12-12', 'end_date' => '2026-12-15',
        ]);
        $b = $this->reservationFor($user, ['status' => 'completed'], ['start_date' => '2026-06-01', 'end_date' => '2026-06-03']);

        $this->actingAs($user)->getJson('/api/v1/reservas?status=completed')
            ->assertJsonCount(1, 'reservations')->assertJsonPath('reservations.0.id', $b->id);

        $this->actingAs($user)->getJson('/api/v1/reservas?search=mistura')
            ->assertJsonCount(1, 'reservations')->assertJsonPath('reservations.0.id', $a->id);

        $number = str_pad((string) $b->id, 4, '0', STR_PAD_LEFT);
        $this->actingAs($user)->getJson('/api/v1/reservas?search=%23'.$number)
            ->assertJsonCount(1, 'reservations')->assertJsonPath('reservations.0.id', $b->id);

        $this->actingAs($user)->getJson('/api/v1/reservas?search=inexistente')
            ->assertJsonCount(0, 'reservations');

        $this->actingAs($user)->getJson('/api/v1/reservas?from=2026-12-01&to=2026-12-31')
            ->assertJsonCount(1, 'reservations')->assertJsonPath('reservations.0.id', $a->id);

        // métricas não dependem dos filtros
        $this->actingAs($user)->getJson('/api/v1/reservas?status=completed')
            ->assertJsonPath('metrics.total_reservations', 2);
    }

    public function test_list_validates_filters(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/reservas?status=xpto&from=01-12-2026&to=2026-01-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'from']);
    }

    public function test_list_requires_authentication(): void
    {
        $this->getJson('/api/v1/reservas')->assertUnauthorized();
    }

    // ---------- GET /reservas/{id} ----------

    public function test_shows_own_reservation_with_items(): void
    {
        $user = User::factory()->create();
        $reservation = $this->reservationFor($user, ['total_amount' => 2680.05]);

        $this->actingAs($user)->getJson("/api/v1/reservas/{$reservation->id}")
            ->assertOk()
            ->assertExactJsonStructure(array_merge(
                array_diff(self::RESERVATION_FIELDS, ['items']),
                ['items' => [self::ITEM_FIELDS]],
            ))
            ->assertJsonPath('id', $reservation->id)
            ->assertJsonPath('reference', '#'.str_pad((string) $reservation->id, 4, '0', STR_PAD_LEFT))
            ->assertJsonPath('total_amount', 2680.05)
            ->assertJsonMissingPath('data')
            ->assertJsonMissingPath('expires_at');
    }

    public function test_show_returns_401_403_404(): void
    {
        $reservation = $this->reservationFor(User::factory()->create());

        $this->getJson("/api/v1/reservas/{$reservation->id}")->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson("/api/v1/reservas/{$reservation->id}")->assertForbidden();
        $this->actingAs(User::factory()->create())->getJson('/api/v1/reservas/999999')->assertNotFound();
    }

    // ---------- POST /reservas/{id}/cancelar ----------

    public function test_cancels_without_refund_when_nothing_was_paid(): void
    {
        Event::fake([ReservationCancelled::class]);
        $user = User::factory()->create();
        $reservation = $this->reservationFor($user, ['status' => 'pending', 'expires_at' => now()->addMinutes(10)]);

        $this->actingAs($user)
            ->postJson("/api/v1/reservas/{$reservation->id}/cancelar", ['reason' => 'Mudança de planos'])
            ->assertOk()
            ->assertJsonPath('message', 'Reserva cancelada com sucesso.')
            ->assertJsonPath('refund', null);

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => 'cancelled']);
        $this->assertDatabaseMissing('payments', ['reservations_id' => $reservation->id, 'type' => 'refund']);
        Event::assertDispatched(ReservationCancelled::class, fn ($e) => $e->reservation->id === $reservation->id
            && $e->reason === 'Mudança de planos' && $e->comment === null);
    }

    public function test_cancels_and_requests_refund_of_what_was_paid(): void
    {
        Event::fake([ReservationCancelled::class]);
        $user = User::factory()->create();
        $reservation = $this->reservationFor($user);
        Payment::factory()->create([
            'reservations_id' => $reservation->id, 'type' => 'payment', 'amount' => 2343.15,
            'status' => 'completed', 'payment_method' => 'credit_card',
        ]);
        Payment::factory()->create([
            'reservations_id' => $reservation->id, 'type' => 'deposit', 'amount' => 300,
            'status' => 'completed', 'payment_method' => 'credit_card',
        ]);

        $this->actingAs($user)
            ->postJson("/api/v1/reservas/{$reservation->id}/cancelar", [
                'reason' => 'Evento adiado ou cancelado', 'comment' => 'O evento foi adiado.',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Reserva cancelada com sucesso. Reembolso de €2.643,15 em processamento.')
            ->assertJsonPath('refund.type', 'refund')
            ->assertJsonPath('refund.amount', 2643.15)
            ->assertJsonPath('refund.status', 'pending')
            ->assertJsonPath('refund.payment_method', 'credit_card')
            ->assertJsonPath('refund.reservations_id', $reservation->id);

        Event::assertDispatched(ReservationCancelled::class, fn ($e) => $e->comment === 'O evento foi adiado.');
    }

    public function test_cannot_cancel_less_than_48_hours_before_start(): void
    {
        $user = User::factory()->create();
        $reservation = $this->reservationFor($user, [], [
            'start_date' => now()->addDay()->toDateString(), 'end_date' => now()->addDays(3)->toDateString(),
        ]);

        $this->actingAs($user)
            ->postJson("/api/v1/reservas/{$reservation->id}/cancelar", ['reason' => 'Mudança de planos'])
            ->assertStatus(409);

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => 'confirmed']);
    }

    public function test_cannot_cancel_cancelled_completed_or_picked_up(): void
    {
        $user = User::factory()->create();
        $cancelled = $this->reservationFor($user, ['status' => 'cancelled']);
        $completed = $this->reservationFor($user, ['status' => 'completed']);
        $pickedUp = $this->reservationFor($user);
        Rental::factory()->create(['reservation_id' => $pickedUp->id]);

        foreach ([$cancelled, $completed, $pickedUp] as $reservation) {
            $this->actingAs($user)
                ->postJson("/api/v1/reservas/{$reservation->id}/cancelar", ['reason' => 'Mudança de planos'])
                ->assertStatus(409)
                ->assertJsonStructure(['message']);
        }
    }

    public function test_cancel_validates_and_checks_ownership(): void
    {
        $owner = User::factory()->create();
        $reservation = $this->reservationFor($owner);

        $this->postJson("/api/v1/reservas/{$reservation->id}/cancelar", ['reason' => 'x'])->assertUnauthorized();

        $this->actingAs($owner)->postJson("/api/v1/reservas/{$reservation->id}/cancelar", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->actingAs(User::factory()->create())
            ->postJson("/api/v1/reservas/{$reservation->id}/cancelar", ['reason' => 'x'])
            ->assertForbidden();

        $this->actingAs($owner)->postJson('/api/v1/reservas/999999/cancelar', ['reason' => 'x'])->assertNotFound();

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => 'confirmed']);
    }

    // ---------- GET /reservas/{id}/levantamento ----------

    public function test_pickup_details_pending_and_picked_up(): void
    {
        config(['reservas.pickup_location' => 'Armazém Principal - Rua Engenheiro Costa Matos, Zona Industrial dos Valdos, Relva, 9500 Ponta Delgada']);
        $user = User::factory()->create();
        $reservation = $this->reservationFor($user, ['pickup_datetime' => '2026-12-12 10:00:00']);
        $number = str_pad((string) $reservation->id, 4, '0', STR_PAD_LEFT);

        $this->actingAs($user)->getJson("/api/v1/reservas/{$reservation->id}/levantamento")
            ->assertOk()
            ->assertExactJsonStructure(['reservation_id', 'pickup_location', 'pickup_datetime', 'status', 'picked_up_at', 'qr_code_reference'])
            ->assertJsonPath('reservation_id', $reservation->id)
            ->assertJsonPath('pickup_location', 'Armazém Principal - Rua Engenheiro Costa Matos, Zona Industrial dos Valdos, Relva, 9500 Ponta Delgada')
            ->assertJsonPath('status', 'pending_pickup')
            ->assertJsonPath('picked_up_at', null)
            ->assertJsonPath('qr_code_reference', "PICKUP-QR-{$number}");

        Rental::factory()->create(['reservation_id' => $reservation->id, 'picked_up_at' => now()]);

        $this->actingAs($user)->getJson("/api/v1/reservas/{$reservation->id}/levantamento")
            ->assertOk()
            ->assertJsonPath('status', 'picked_up');
    }

    public function test_pickup_returns_409_for_delivery_and_401_403_404(): void
    {
        $user = User::factory()->create();
        $delivery = $this->reservationFor($user, ['delivery_method' => 'delivery', 'delivery_address' => 'Parque Urbano']);

        $this->getJson("/api/v1/reservas/{$delivery->id}/levantamento")->assertUnauthorized();
        $this->actingAs($user)->getJson("/api/v1/reservas/{$delivery->id}/levantamento")->assertStatus(409);
        $this->actingAs(User::factory()->create())->getJson("/api/v1/reservas/{$delivery->id}/levantamento")->assertForbidden();
        $this->actingAs($user)->getJson('/api/v1/reservas/999999/levantamento')->assertNotFound();
    }

    // ---------- GET /reservas/{id}/fatura ----------

    public function test_returns_bill_as_json(): void
    {
        $user = User::factory()->create();
        $reservation = $this->reservationFor($user);
        Bill::factory()->create([
            'reservations_id' => $reservation->id, 'invoice_number' => 'FT 2026/0418', 'status' => 'paid',
            'subtotal' => 1905, 'tax_rate' => 23, 'tax_amount' => 438.15, 'total_amount' => 2343.15,
        ]);

        $this->actingAs($user)->getJson("/api/v1/reservas/{$reservation->id}/fatura")
            ->assertOk()
            ->assertExactJsonStructure([
                'id', 'reservations_id', 'invoice_number', 'status', 'subtotal', 'tax_rate', 'tax_amount',
                'total_amount', 'issued_at', 'created_at', 'updated_at',
            ])
            ->assertJsonPath('invoice_number', 'FT 2026/0418')
            ->assertJsonPath('total_amount', 2343.15);
    }

    public function test_bill_returns_404_when_missing_and_403_for_others(): void
    {
        $user = User::factory()->create();
        $reservation = $this->reservationFor($user);

        $this->actingAs($user)->getJson("/api/v1/reservas/{$reservation->id}/fatura")->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson("/api/v1/reservas/{$reservation->id}/fatura")->assertForbidden();
        $this->actingAs($user)->getJson('/api/v1/reservas/999999/fatura')->assertNotFound();
    }

    public function test_bill_requires_authentication(): void
    {
        $this->getJson('/api/v1/reservas/1/fatura')->assertUnauthorized();
    }
}
