<?php

namespace Tests\Feature\Pagamentos;

use App\Models\DepositSettlement;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Admin · Acertos da caução (/admin/acertos → Admin/Acertos).
 */
class AdminAcertosPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_the_settlements_with_counts_and_filter(): void
    {
        $client = User::factory()->create(['name' => 'Ana Ribeiro']);
        foreach (['review', 'disputed', 'settled'] as $status) {
            $reservation = Reservation::factory()->create(['user_id' => $client->id, 'status' => 'completed']);
            DepositSettlement::query()->create([
                'reservations_id' => $reservation->id, 'user_id' => $client->id, 'status' => $status,
                'payment_method' => 'credit_card', 'deposit' => 100, 'damage_fee' => 80,
            ]);
        }
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/acertos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Acertos')
                ->has('settlements', 3)
                ->where('settlements.0.status', 'disputed')
                ->where('settlements.0.client_name', 'Ana Ribeiro')
                ->where('counts', ['review' => 1, 'proposed' => 0, 'disputed' => 1, 'settled' => 1])
                ->where('filters.status', ''));

        $this->actingAs($admin)->get('/admin/acertos?status=review')
            ->assertInertia(fn (Assert $page) => $page->has('settlements', 1)->where('filters.status', 'review'));
    }

    public function test_only_the_admin_gets_in(): void
    {
        $this->get('/admin/acertos')->assertRedirect();
        $this->actingAs(User::factory()->create())->get('/admin/acertos')->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->get('/admin/acertos')->assertForbidden();
    }
}
