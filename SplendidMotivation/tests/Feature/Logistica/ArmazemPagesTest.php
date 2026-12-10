<?php

namespace Tests\Feature\Logistica;

use App\Models\Delivery;
use App\Models\Equipment;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Páginas do armazém com dados reais: /ops/levantamentos (ecrã 25), /ops/levantamentos/{reservation}
 * (ecrã 26) e /ops/devolucoes/{rental} (ecrã 27).
 */
class ArmazemPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Atlantic/Azores']);
        $this->travelTo(Carbon::parse('2026-12-12 10:00', 'Atlantic/Azores'));
        $this->staff = User::factory()->staff()->create();
    }

    private function reservation(string $status, string $start, string $end): Reservation
    {
        $reservation = Reservation::factory()->create([
            'user_id' => User::factory()->create(['name' => 'Carla Mendes'])->id, 'status' => $status,
            'delivery_method' => 'pickup', 'delivery_address' => null, 'expires_at' => null,
            'pickup_datetime' => Carbon::parse("{$start} 14:00", 'Atlantic/Azores')->utc(),
        ]);
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id, 'quantity' => 2, 'price_per_day' => 18, 'start_date' => $start, 'end_date' => $end,
            'equipment_id' => Equipment::factory()->create(['name' => 'Projetor Laser'])->id,
        ]);

        return $reservation;
    }

    public function test_movements_page_lists_the_day(): void
    {
        $pickup = $this->reservation('confirmed', '2026-12-12', '2026-12-14');
        $late = $this->reservation('in_progress', '2026-12-05', '2026-12-10');
        Rental::factory()->create(['reservation_id' => $late->id, 'staff_id' => $this->staff->id, 'status' => 'active']);

        $this->actingAs($this->staff)->get('/ops/levantamentos')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Levantamentos')
                ->where('date', '2026-12-12')
                ->where('today', '2026-12-12')
                ->where('stats.0.value', '1')
                ->where('stats.2.value', '1')
                ->where('pickups.0.id', $pickup->id)
                ->where('pickups.0.time', '14:00')
                ->where('pickups.0.status', 'to_pick_up')
                ->missing('returns'));

        $this->actingAs($this->staff)->get('/ops/levantamentos?date=2026-12-13')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('date', '2026-12-13')->has('pickups', 0));
    }

    public function test_returns_page_groups_collected_overdue_today_and_next_days(): void
    {
        $rentalFor = fn (Reservation $r) => Rental::factory()->create(['reservation_id' => $r->id, 'staff_id' => $this->staff->id, 'status' => 'active']);

        $late = $rentalFor($this->reservation('in_progress', '2026-12-05', '2026-12-10'));
        $today = $rentalFor($this->reservation('in_progress', '2026-12-09', '2026-12-12'));
        $soon = $rentalFor($this->reservation('in_progress', '2026-12-10', '2026-12-16'));
        $rentalFor($this->reservation('in_progress', '2026-12-10', '2026-12-25')); // fora dos 7 dias
        $collectedReservation = $this->reservation('in_progress', '2026-12-10', '2026-12-30');
        $collected = $rentalFor($collectedReservation);
        Delivery::factory()->create([
            'reservations_id' => $collectedReservation->id, 'staff_id' => $this->staff->id, 'type' => Delivery::TYPE_COLLECTION,
            'is_delivered' => true, 'scheduled_at' => now()->subHours(2), 'completed_at' => now()->subHour(),
        ]);

        $this->actingAs($this->staff)->get('/ops/devolucoes')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Devolucoes')
                ->where('stats.0.value', '1')
                ->where('stats.1.value', '1')
                ->where('stats.2.value', '1')
                ->where('sections.0.id', 'por-conferir')
                ->where('sections.0.rows.0.id', $collected->id)
                ->where('sections.0.rows.0.status', 'collected')
                ->where('sections.1.rows.0.id', $late->id)
                ->where('sections.1.rows.0.time', '10 dez · 2 dias')
                ->where('sections.2.rows.0.id', $today->id)
                ->where('sections.2.rows.0.time', 'Hoje')
                ->has('sections.3.rows', 1)
                ->where('sections.3.rows.0.id', $soon->id)
                ->where('sections.3.rows.0.status', 'scheduled'));

        // Outro dia no calendário: as previstas para 25 dez (fora dos 7 dias), sem repetir nas próximas.
        $this->actingAs($this->staff)->get('/ops/devolucoes?date=2026-12-25')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Devolucoes')
                ->where('date', '2026-12-25')
                ->where('today', '2026-12-12')
                ->where('stats.2.value', '1') // as métricas continuam a ser as de hoje
                ->where('sections.2.id', 'dia')
                ->where('sections.2.title', 'Devoluções de 25 dez')
                ->has('sections.2.rows', 1)
                ->where('sections.2.rows.0.time', '25 dez')
                ->has('sections.3.rows', 1)
                ->where('sections.3.rows.0.id', $soon->id));

        $this->actingAs($this->staff)->get('/ops/devolucoes?date=amanha')->assertRedirect();
    }

    public function test_movements_page_opens_any_day(): void
    {
        $later = $this->reservation('confirmed', '2026-12-28', '2026-12-30');

        $this->actingAs($this->staff)->get('/ops/levantamentos?date=2026-12-28')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Levantamentos')
                ->where('date', '2026-12-28')
                ->where('today', '2026-12-12')
                ->where('pickups.0.id', $later->id));
    }

    public function test_pickup_page_shows_the_reservation_and_blocks_future_pickups(): void
    {
        $reservation = $this->reservation('confirmed', '2026-12-12', '2026-12-14');
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'deposit', 'amount' => 80, 'status' => 'completed', 'payment_method' => 'credit_card', 'transaction_reference' => 'pi_h']);

        $this->actingAs($this->staff)->get("/ops/levantamentos/{$reservation->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/RegistarLevantamento')
                ->where('pickup.customer', 'Carla Mendes')
                ->where('pickup.status', 'Por levantar')
                ->where('pickup.payment', 'Pago por cartão')
                ->where('pickup.deposit', 80)
                ->where('pickup.items.0.name', 'Projetor Laser')
                ->where('pickup.items.0.detail', '2 unidades')
                ->where('pickup.blocker', null)
                ->where('pickup.picked_up', null));

        $future = $this->reservation('confirmed', '2026-12-20', '2026-12-22');
        $this->actingAs($this->staff)->get("/ops/levantamentos/{$future->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('pickup.blocker', 'O levantamento está marcado para 20/12/2026: ainda não pode ser registado.'));
    }

    public function test_devolution_page_suggests_the_late_fee_and_404s_once_returned(): void
    {
        $reservation = $this->reservation('in_progress', '2026-12-05', '2026-12-10');
        $rental = Rental::factory()->create(['reservation_id' => $reservation->id, 'staff_id' => $this->staff->id, 'status' => 'active']);

        $this->actingAs($this->staff)->get("/ops/devolucoes/{$rental->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/RegistarDevolucao')
                ->where('devolution.reservation_id', $reservation->id)
                ->where('devolution.due', '2026-12-10')
                ->where('devolution.late_days', 2)
                ->where('devolution.late_fee_per_day', 36)
                ->where('devolution.deposit', 0)
                ->where('devolution.charge_method', 'sem pagamento registado')
                ->where('devolution.items.0.quantity', 2)
                ->has('devolution.severities', 3));

        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => [
            ['equipment_id' => $reservation->items->first()->equipment_id, 'quantity' => 2, 'condition_status' => 'good'],
        ]])->assertOk();

        $this->actingAs($this->staff)->get("/ops/devolucoes/{$rental->id}")->assertNotFound();
    }

    public function test_devolution_page_shows_the_card_used(): void
    {
        $reservation = $this->reservation('in_progress', '2026-12-09', '2026-12-12');
        $rental = Rental::factory()->create(['reservation_id' => $reservation->id, 'staff_id' => $this->staff->id, 'status' => 'active']);
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'payment', 'amount' => 100, 'status' => 'completed',
            'payment_method' => 'credit_card', 'card_brand' => 'visa', 'card_last4' => '4242', 'transaction_reference' => 'pi_x']);

        $this->actingAs($this->staff)->get("/ops/devolucoes/{$rental->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('devolution.charge_method', 'Visa •••• 4242')->where('devolution.card', true));
    }

    public function test_collected_equipment_is_not_late_when_collected_on_the_scheduled_day(): void
    {
        $reservation = $this->reservation('in_progress', '2026-12-08', '2026-12-11');
        $rental = Rental::factory()->create(['reservation_id' => $reservation->id, 'staff_id' => $this->staff->id, 'status' => 'active']);
        Delivery::factory()->create([
            'reservations_id' => $reservation->id, 'staff_id' => $this->staff->id, 'type' => Delivery::TYPE_COLLECTION, 'is_delivered' => true,
            'scheduled_at' => Carbon::parse('2026-12-12 09:00', 'Atlantic/Azores')->utc(), 'completed_at' => Carbon::parse('2026-12-12 09:20', 'Atlantic/Azores')->utc(),
        ]);

        $this->actingAs($this->staff)->get("/ops/devolucoes/{$rental->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('devolution.late_days', 0)
                ->where('devolution.due_time', '09:00')
                ->where('devolution.collected_at', '12/12/2026, 09:20'));
    }
}
