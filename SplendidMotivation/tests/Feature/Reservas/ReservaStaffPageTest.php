<?php

namespace Tests\Feature\Reservas;

use App\Models\Delivery;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Staff · Reserva (/ops/reservas/{id}): aberta pelo botão "Ver encomenda" das notificações.
 */
class ReservaStaffPageTest extends TestCase
{
    use RefreshDatabase;

    private Reservation $reservation;

    private User $driver;

    protected function setUp(): void
    {
        parent::setUp();

        $client = User::factory()->create(['name' => 'Ana Ribeiro']);
        $this->driver = User::factory()->staff()->create(['name' => 'Marta Costa']);
        $this->reservation = Reservation::factory()->create([
            'user_id' => $client->id, 'status' => 'confirmed', 'expires_at' => null, 'total_amount' => 469,
        ]);
        ReservationItem::factory()->create([
            'reservation_id' => $this->reservation->id, 'start_date' => '2026-12-12', 'end_date' => '2026-12-15',
            'quantity' => 2, 'price_per_day' => 50,
        ]);
        Delivery::factory()->create([
            'reservations_id' => $this->reservation->id, 'staff_id' => $this->driver->id, 'type' => 'delivery',
            'is_delivered' => false, 'completed_at' => null,
            'address' => 'Rua do Mercado 5', 'postal_code' => '9560-100', 'city' => 'Lagoa',
            'scheduled_at' => Carbon::parse('2026-12-12 10:00', 'Atlantic/Azores')->utc(),
        ]);
    }

    public function test_staff_sees_the_reservation_with_address_only_on_their_own_stop(): void
    {
        $this->actingAs($this->driver)->get('/ops/reservas/'.$this->reservation->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/Reserva')
                ->where('reservation.id', $this->reservation->id)
                ->where('reservation.customer', 'Ana Ribeiro')
                ->where('reservation.status', 'confirmed')
                ->where('reservation.start_date', '2026-12-12')
                ->where('reservation.end_date', '2026-12-15')
                ->has('reservation.items', 1)
                ->where('reservation.items.0.subtotal', 300)
                ->where('reservation.totals.subtotal', 300)
                ->where('reservation.stops.0.type', 'Entrega')
                ->where('reservation.stops.0.when', '12 dez, 10:00')
                ->where('reservation.stops.0.staff', 'Marta Costa')
                ->where('reservation.stops.0.mine', true)
                ->where('reservation.stops.0.address', 'Rua do Mercado 5, 9560-100 Lagoa')
                ->where('reservation.pickup', false));
    }

    public function test_other_staff_and_admins_do_not_see_the_address(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/ops/reservas/'.$this->reservation->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('reservation.stops.0.mine', false)
                ->where('reservation.stops.0.address', null)
                ->where('reservation.stops.0.city', 'Lagoa'));
    }

    public function test_pickup_in_the_warehouse(): void
    {
        $reservation = Reservation::factory()->create(['status' => 'confirmed', 'expires_at' => null]);
        ReservationItem::factory()->create(['reservation_id' => $reservation->id]);

        $this->actingAs($this->driver)->get('/ops/reservas/'.$reservation->id)
            ->assertInertia(fn (Assert $page) => $page->where('reservation.pickup', true)->has('reservation.stops', 0));
    }

    public function test_clients_get_403_and_guests_go_to_login(): void
    {
        $this->actingAs(User::factory()->create())->get('/ops/reservas/'.$this->reservation->id)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->get('/ops/reservas/'.$this->reservation->id)->assertRedirect();
    }

    public function test_unknown_reservation_returns_404(): void
    {
        $this->actingAs($this->driver)->get('/ops/reservas/999999')->assertNotFound();
    }
}
