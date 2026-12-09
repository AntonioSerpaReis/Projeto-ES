<?php

namespace Tests\Feature\Utilizadores;

use App\Contracts\Auth0Management;
use App\Exceptions\Utilizadores\Auth0ManagementException;
use App\Models\CartItem;
use App\Models\Notification;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UtilizadoresApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin']);
    }

    private function mockAuth0(?callable $expectations = null): void
    {
        $this->mock(Auth0Management::class, $expectations ?? fn (MockInterface $m) => $m->shouldIgnoreMissing());
    }

    // ---------- GET /utilizadores ----------

    public function test_admin_lists_users_with_contract_shape(): void
    {
        User::factory()->count(2)->create();

        $this->actingAs($this->admin)
            ->getJson('/api/v1/utilizadores')
            ->assertOk()
            ->assertJsonStructure(['total', 'current_page', 'items' => [['id', 'name', 'email', 'role', 'deleted_at']]])
            ->assertJsonPath('total', 3)
            ->assertJsonPath('current_page', 1);
    }

    public function test_filters_by_role_search_and_include_deleted(): void
    {
        User::factory()->staff()->create(['name' => 'Rui Staff']);
        User::factory()->create(['name' => 'Ana Cliente', 'nif' => '123456789']);
        User::factory()->create(['name' => 'Desativado'])->delete();

        $this->actingAs($this->admin)->getJson('/api/v1/utilizadores?role=staff')
            ->assertJsonPath('total', 1)->assertJsonPath('items.0.name', 'Rui Staff');

        $this->actingAs($this->admin)->getJson('/api/v1/utilizadores?search=123456789')
            ->assertJsonPath('total', 1)->assertJsonPath('items.0.name', 'Ana Cliente');

        $this->actingAs($this->admin)->getJson('/api/v1/utilizadores')->assertJsonPath('total', 3);
        $this->actingAs($this->admin)->getJson('/api/v1/utilizadores?include_deleted=true')->assertJsonPath('total', 4);
    }

    public function test_invalid_filters_return_422(): void
    {
        $this->actingAs($this->admin)->getJson('/api/v1/utilizadores?role=chefe')
            ->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    // ---------- autorização ----------

    public function test_guest_gets_401(): void
    {
        $other = User::factory()->create(['name' => 'Ana Costa']);

        $this->getJson('/api/v1/utilizadores')->assertUnauthorized();
        $this->getJson("/api/v1/utilizadores/{$other->id}")->assertUnauthorized();
        $this->putJson("/api/v1/utilizadores/{$other->id}", ['name' => 'X'])->assertUnauthorized();
        $this->deleteJson("/api/v1/utilizadores/{$other->id}")->assertUnauthorized();

        $this->assertDatabaseHas('users', ['id' => $other->id, 'name' => 'Ana Costa', 'deleted_at' => null]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonAdminRoles(): array
    {
        return ['staff' => ['staff'], 'cliente' => ['user']];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_gets_403_on_every_endpoint(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $other = User::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/utilizadores')->assertForbidden();
        $this->actingAs($user)->getJson("/api/v1/utilizadores/{$other->id}")->assertForbidden();
        $this->actingAs($user)->putJson("/api/v1/utilizadores/{$other->id}", ['name' => 'X'])->assertForbidden();
        $this->actingAs($user)->deleteJson("/api/v1/utilizadores/{$other->id}")->assertForbidden();
    }

    // ---------- GET /utilizadores/{id} ----------

    public function test_show_returns_user_including_deactivated(): void
    {
        $user = User::factory()->create();
        $user->delete();

        $this->actingAs($this->admin)->getJson("/api/v1/utilizadores/{$user->id}")
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('deleted_at', fn ($v) => $v !== null);
    }

    public function test_show_returns_404_for_unknown_user(): void
    {
        $this->actingAs($this->admin)->getJson('/api/v1/utilizadores/99999')
            ->assertNotFound()->assertExactJson(['message' => 'Não encontrado.']);
    }

    // ---------- PUT /utilizadores/{id} ----------

    public function test_changing_role_updates_auth0_and_local_user(): void
    {
        $user = User::factory()->create();
        $this->mockAuth0(fn (MockInterface $m) => $m->shouldReceive('setRole')->once()->withArgs(
            fn ($u, $role) => $u->is($user) && $role === 'staff'
        ));

        $this->actingAs($this->admin)->putJson("/api/v1/utilizadores/{$user->id}", ['role' => 'staff', 'name' => 'Novo Nome'])
            ->assertOk()
            ->assertJsonPath('message', 'Utilizador atualizado com sucesso.')
            ->assertJsonPath('user.role', 'staff')
            ->assertJsonPath('user.name', 'Novo Nome');
    }

    public function test_role_is_not_changed_when_auth0_fails(): void
    {
        $user = User::factory()->create();
        $this->mockAuth0(fn (MockInterface $m) => $m->shouldReceive('setRole')->andThrow(new Auth0ManagementException('x')));

        $this->actingAs($this->admin)->putJson("/api/v1/utilizadores/{$user->id}", ['role' => 'admin'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'Não foi possível atualizar a conta no Auth0. Tenta novamente mais tarde.');

        $this->assertSame('user', $user->fresh()->role);
    }

    public static function auth0Problems(): array
    {
        return [
            'sem app M2M' => [Auth0ManagementException::NOT_CONFIGURED, null, 'AUTH0_MANAGEMENT_CLIENT_ID'],
            'app M2M sem autorização' => [Auth0ManagementException::NOT_AUTHORIZED, null, 'Auth0 Management API'],
            'role inexistente' => [Auth0ManagementException::ROLE_MISSING, 'staff', 'O role "staff" não existe no Auth0'],
        ];
    }

    #[DataProvider('auth0Problems')]
    public function test_admin_sees_what_to_fix_in_auth0(string $reason, ?string $role, string $expected): void
    {
        $user = User::factory()->create();
        $this->mockAuth0(fn (MockInterface $m) => $m->shouldReceive('setRole')
            ->andThrow(new Auth0ManagementException('x', $reason, $role)));

        $response = $this->actingAs($this->admin)->putJson("/api/v1/utilizadores/{$user->id}", ['role' => 'staff'])
            ->assertStatus(503);

        $this->assertStringContainsString($expected, $response->json('message'));
        $this->assertSame('user', $user->fresh()->role);
    }

    public function test_admin_cannot_change_own_role(): void
    {
        $this->mockAuth0(fn (MockInterface $m) => $m->shouldNotReceive('setRole'));

        $this->actingAs($this->admin)->putJson("/api/v1/utilizadores/{$this->admin->id}", ['role' => 'user'])
            ->assertStatus(409);
    }

    public function test_restore_reactivates_and_unblocks_in_auth0(): void
    {
        $user = User::factory()->create();
        $user->delete();
        $this->mockAuth0(fn (MockInterface $m) => $m->shouldReceive('setBlocked')->once()->withArgs(
            fn ($u, $blocked) => $u->is($user) && $blocked === false
        ));

        $this->actingAs($this->admin)->putJson("/api/v1/utilizadores/{$user->id}", ['restore' => true])
            ->assertOk()->assertJsonPath('user.deleted_at', null);

        $this->assertNotSoftDeleted($user);
    }

    public function test_update_validation_errors(): void
    {
        $user = User::factory()->create();
        $this->mockAuth0();

        $this->actingAs($this->admin)->putJson("/api/v1/utilizadores/{$user->id}", [
            'role' => 'chefe', 'email' => 'x@example.com', 'name' => '',
        ])->assertUnprocessable()->assertJsonValidationErrors(['role', 'email', 'name']);
    }

    public function test_update_returns_404_for_unknown_user(): void
    {
        $this->actingAs($this->admin)->putJson('/api/v1/utilizadores/99999', ['name' => 'X'])->assertNotFound();
    }

    // ---------- DELETE /utilizadores/{id} ----------

    public function test_remove_without_history_deletes_in_auth0_and_database(): void
    {
        $user = User::factory()->create();
        CartItem::factory()->create(['user_id' => $user->id]);
        Notification::factory()->create(['users_id' => $user->id]);
        $this->mockAuth0(fn (MockInterface $m) => $m->shouldReceive('deleteUser')->once()->withArgs(fn ($u) => $u->is($user)));

        $this->actingAs($this->admin)->deleteJson("/api/v1/utilizadores/{$user->id}")
            ->assertOk()
            ->assertExactJson(['message' => 'Utilizador removido com sucesso.', 'anonymized' => false]);

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('cart_items', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('notifications', ['users_id' => $user->id]);
    }

    public function test_remove_with_reservations_anonymizes_and_keeps_history(): void
    {
        $user = User::factory()->create(['name' => 'João Silva', 'nif' => '123456789', 'phone' => '+351912345678']);
        $reservation = Reservation::factory()->for($user)->create(['status' => 'completed']);
        $this->mockAuth0(fn (MockInterface $m) => $m->shouldReceive('deleteUser')->once());

        $this->actingAs($this->admin)->deleteJson("/api/v1/utilizadores/{$user->id}")
            ->assertOk()
            ->assertJsonPath('anonymized', true);

        $row = User::withTrashed()->find($user->id);
        $this->assertNotNull($row->anonymized_at);
        $this->assertSoftDeleted($row);
        $this->assertSame('Utilizador removido', $row->name);
        $this->assertSame("removido-{$user->id}@anonimo.invalid", $row->email);
        $this->assertNull($row->nif);
        $this->assertNull($row->phone);
        $this->assertNull($row->auth0_id);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'user_id' => $user->id]);

        // Já não aparece na gestão de utilizadores.
        $this->actingAs($this->admin)->getJson('/api/v1/utilizadores?include_deleted=1&search=removido')
            ->assertJsonPath('total', 0);
        $this->actingAs($this->admin)->getJson("/api/v1/utilizadores/{$user->id}")->assertNotFound();
    }

    public function test_remove_staff_with_operations_anonymizes(): void
    {
        $staff = User::factory()->staff()->create();
        Rental::factory()->create(['staff_id' => $staff->id]);
        $this->mockAuth0(fn (MockInterface $m) => $m->shouldReceive('deleteUser')->once());

        $this->actingAs($this->admin)->deleteJson("/api/v1/utilizadores/{$staff->id}")
            ->assertOk()
            ->assertJsonPath('anonymized', true);

        $this->assertNotNull(User::withTrashed()->find($staff->id)->anonymized_at);
    }

    public function test_remove_also_works_for_account_deactivated_in_profile(): void
    {
        $user = User::factory()->create();
        $user->delete();
        $this->mockAuth0(fn (MockInterface $m) => $m->shouldReceive('deleteUser')->once());

        $this->actingAs($this->admin)->deleteJson("/api/v1/utilizadores/{$user->id}")->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_nothing_changes_when_auth0_delete_fails(): void
    {
        $user = User::factory()->create();
        $this->mockAuth0(fn (MockInterface $m) => $m->shouldReceive('deleteUser')
            ->andThrow(new Auth0ManagementException('x', Auth0ManagementException::NOT_AUTHORIZED)));

        $response = $this->actingAs($this->admin)->deleteJson("/api/v1/utilizadores/{$user->id}")
            ->assertStatus(503);

        $this->assertStringContainsString('delete:users', $response->json('message'));
        $this->assertNotSoftDeleted($user);
    }

    public function test_cannot_remove_self_or_user_with_active_reservations(): void
    {
        $this->mockAuth0(fn (MockInterface $m) => $m->shouldNotReceive('deleteUser'));
        $client = User::factory()->create();
        Reservation::factory()->for($client)->create(['status' => 'pending']);

        $this->actingAs($this->admin)->deleteJson("/api/v1/utilizadores/{$this->admin->id}")
            ->assertStatus(409)->assertJsonPath('message', 'Não podes remover a tua própria conta.');

        $this->actingAs($this->admin)->deleteJson("/api/v1/utilizadores/{$client->id}")
            ->assertStatus(409)->assertJsonPath('message', 'O utilizador tem reservas ativas.');

        $this->assertNotSoftDeleted($client);
    }

    public function test_remove_returns_404_for_unknown_user(): void
    {
        $this->actingAs($this->admin)->deleteJson('/api/v1/utilizadores/99999')->assertNotFound();
    }
}
