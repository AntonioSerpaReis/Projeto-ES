<?php

namespace Tests\Feature\Utilizadores;

use App\Models\Reservation;
use App\Models\User;
use App\Services\Utilizadores\UserSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EliminarContaTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_can_delete_account_and_is_logged_out_on_auth0(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->delete('/perfil', [], ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('logout'));

        $this->assertSoftDeleted($user);
    }

    public function test_deactivated_account_cannot_log_in_again(): void
    {
        $user = User::factory()->create(['auth0_id' => 'auth0|abc']);
        $this->actingAs($user)->delete('/perfil');

        $this->assertNull(app(UserSyncService::class)->syncFromClaims([
            'sub' => 'auth0|abc', 'email' => $user->email, 'email_verified' => true,
        ]));
    }

    public function test_cannot_delete_with_active_reservations(): void
    {
        $user = User::factory()->create();
        Reservation::factory()->for($user)->create(['status' => 'confirmed']);

        $this->actingAs($user)
            ->from('/perfil')
            ->delete('/perfil')
            ->assertRedirect('/perfil')
            ->assertSessionHas('error', 'Tens reservas ativas. Cancela-as ou espera que terminem antes de eliminar a conta.');

        $this->assertNotSoftDeleted($user);
    }

    public function test_finished_reservations_do_not_block_deletion(): void
    {
        $user = User::factory()->create();
        Reservation::factory()->for($user)->create(['status' => 'completed']);
        Reservation::factory()->for($user)->create(['status' => 'cancelled']);

        $this->actingAs($user)->delete('/perfil');

        $this->assertSoftDeleted($user);
    }

    public function test_admin_cannot_delete_own_account_here(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete('/perfil')->assertSessionHas('error');

        $this->assertNotSoftDeleted($admin);
    }

    public function test_guest_cannot_delete(): void
    {
        $this->delete('/perfil')->assertRedirect(route('login'));
    }
}
