<?php

namespace Tests\Feature\Pagamentos;

use App\Models\DepositSettlement;
use App\Models\Notification;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Página do acerto da caução (/reservas/{id}/acerto → Cliente/Acerto) e o link no Histórico.
 */
class AcertoPageTest extends TestCase
{
    use RefreshDatabase;

    private function settlement(User $client, array $overrides = []): Reservation
    {
        $reservation = Reservation::factory()->create(['user_id' => $client->id, 'status' => 'completed']);
        DepositSettlement::query()->create(array_merge([
            'reservations_id' => $reservation->id, 'user_id' => $client->id, 'status' => 'proposed', 'payment_method' => 'credit_card',
            'deposit' => 100, 'late_fee' => 30, 'proposed_late_fee' => 30, 'contest_deadline' => now()->addHours(48),
        ], $overrides));

        return $reservation;
    }

    public function test_client_sees_the_settlement_page(): void
    {
        $client = User::factory()->create();
        $reservation = $this->settlement($client);

        $this->actingAs($client)->get("/reservas/{$reservation->id}/acerto")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Cliente/Acerto')
                ->where('settlement.reservation_id', $reservation->id)
                ->where('settlement.status', 'proposed')
                ->where('settlement.can_contest', true)
                ->has('stripe_key')
                ->has('phone'));
    }

    public function test_errors(): void
    {
        $client = User::factory()->create();
        $reservation = $this->settlement($client);

        $this->get("/reservas/{$reservation->id}/acerto")->assertRedirect();
        $this->actingAs(User::factory()->create())->get("/reservas/{$reservation->id}/acerto")->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get("/reservas/{$reservation->id}/acerto")->assertForbidden();
        $this->actingAs($client)->get('/reservas/999999/acerto')->assertNotFound();
    }

    public function test_deposit_notifications_link_to_the_settlement(): void
    {
        $client = User::factory()->create();
        $reservation = $this->settlement($client);
        Notification::factory()->create(['users_id' => $client->id, 'reservations_id' => $reservation->id, 'type' => 'deposit']);
        $admin = User::factory()->admin()->create();
        Notification::factory()->create(['users_id' => $admin->id, 'reservations_id' => $reservation->id, 'type' => 'deposit']);

        $this->actingAs($client)->get('/notificacoes')
            ->assertInertia(fn (Assert $page) => $page->where('notifications.0.action', ['label' => 'Ver acerto', 'href' => "/reservas/{$reservation->id}/acerto"]));
        $this->actingAs($admin)->get('/ops/notificacoes')
            ->assertInertia(fn (Assert $page) => $page->where('notifications.0.action', ['label' => 'Ver acertos', 'href' => '/admin/acertos']));
    }

    public function test_history_links_to_the_settlement_and_flags_the_debt(): void
    {
        $client = User::factory()->create();
        $reservation = $this->settlement($client, ['status' => 'settled', 'outstanding' => 50, 'settled_at' => now()]);

        $this->actingAs($client)->get('/reservas')
            ->assertInertia(fn (Assert $page) => $page->component('Cliente/Historico')
                ->where('reservations.0.id', $reservation->id)
                ->where('reservations.0.settlement', ['status' => 'settled', 'debt' => true])
                ->where('reservations.0.deposit_status', 'Valor em dívida'));
    }
}
