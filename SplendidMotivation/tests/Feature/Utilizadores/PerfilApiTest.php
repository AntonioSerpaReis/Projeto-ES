<?php

namespace Tests\Feature\Utilizadores;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerfilApiTest extends TestCase
{
    use RefreshDatabase;

    /** Campos do schema User (utilizadoresopenapi_1.yaml 1.3.0). */
    private const USER_FIELDS = [
        'id', 'name', 'email', 'role', 'nif', 'billing_name', 'address', 'phone', 'avatar_url',
        'postal_code', 'city', 'country', 'notify_reservations', 'notify_reminders', 'notify_promotions',
        'email_verified_at', 'deleted_at', 'created_at', 'updated_at',
    ];

    public function test_get_perfil_returns_user_schema_with_session(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/v1/perfil')->assertOk();

        $response->assertExactJsonStructure(self::USER_FIELDS)
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email)
            ->assertJsonMissingPath('auth0_id')
            ->assertJsonMissingPath('remember_token');
    }

    public function test_get_perfil_works_with_bearer_token_guard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'api')->getJson('/api/v1/perfil')->assertOk()->assertJsonPath('id', $user->id);
    }

    public function test_get_perfil_requires_authentication(): void
    {
        $this->getJson('/api/v1/perfil')->assertUnauthorized()->assertExactJson(['message' => 'Não autenticado.']);
        $this->get('/api/v1/perfil')->assertUnauthorized()->assertHeader('content-type', 'application/json');
    }

    public function test_unknown_api_route_returns_json_404_in_portuguese(): void
    {
        $this->getJson('/api/v1/nao-existe')->assertNotFound()->assertExactJson(['message' => 'Não encontrado.']);
    }

    public function test_put_perfil_updates_only_sent_fields(): void
    {
        $user = User::factory()->create(['city' => 'Lagoa', 'notify_promotions' => false]);

        $this->actingAs($user)->putJson('/api/v1/perfil', [
            'name' => 'Ana Costa',
            'billing_name' => 'Eventos Costa, Lda.',
            'phone' => '912 345 678',
            'notify_promotions' => true,
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Perfil atualizado com sucesso.')
            ->assertJsonPath('user.name', 'Ana Costa')
            ->assertJsonPath('user.billing_name', 'Eventos Costa, Lda.')
            ->assertJsonPath('user.phone', '+351912345678')
            ->assertJsonPath('user.notify_promotions', true)
            ->assertJsonPath('user.city', 'Lagoa');
    }

    public function test_put_perfil_rejects_email_and_role(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/perfil', ['email' => 'novo@example.com', 'role' => 'admin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'role']);

        $this->assertSame('user', $user->fresh()->role);
    }

    public function test_put_perfil_validates_nif_phone_and_required_fields(): void
    {
        User::factory()->create(['phone' => '+351912345678']);
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/perfil', [
            'nif' => '123456780',
            'phone' => '912 345 678',
            'name' => '',
            'notify_reminders' => 'talvez',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'nif' => 'O NIF não é válido. Confirma os algarismos.',
                'phone' => 'Este telemóvel já está a ser usado.',
                'name' => 'O campo nome é obrigatório.',
                'notify_reminders',
            ]);
    }

    public function test_put_perfil_requires_authentication(): void
    {
        $this->putJson('/api/v1/perfil', ['name' => 'X'])->assertUnauthorized();
    }
}
