<?php

namespace Tests\Feature\Utilizadores;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PerfilPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_renders_with_profile(): void
    {
        $user = User::factory()->create(['billing_name' => 'Eventos Silva']);

        $this->actingAs($user)
            ->get('/perfil')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cliente/Perfil')
                ->where('profile.id', $user->id)
                ->where('profile.email', $user->email)
                ->where('profile.billing_name', 'Eventos Silva')
                ->where('profile.notify_reservations', true)
                ->missing('profile.auth0_id'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/perfil')->assertRedirect(route('login'));
    }

    public function test_incomplete_profile_goes_to_completar_perfil_first(): void
    {
        $user = User::factory()->create(['nif' => null]);

        $this->actingAs($user)->get('/perfil')->assertRedirect(route('completar-perfil'));
    }

    public function test_update_saves_and_returns_with_success_message(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/perfil')
            ->put('/perfil', [
                'name' => 'João Silva',
                'billing_name' => 'Eventos Silva, Lda.',
                'address' => 'Rua Exemplo 12, 2.º Esq.',
                'postal_code' => '9500-000',
                'city' => 'Ponta Delgada',
                'country' => 'Portugal',
                'notify_promotions' => true,
            ])
            ->assertRedirect('/perfil')
            ->assertSessionHas('success', 'Perfil atualizado com sucesso.');

        $user->refresh();
        $this->assertSame('João Silva', $user->name);
        $this->assertSame('Eventos Silva, Lda.', $user->billing_name);
        $this->assertSame('Ponta Delgada', $user->city);
        $this->assertTrue($user->notify_promotions);
    }

    public function test_update_shows_validation_errors(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/perfil')
            ->put('/perfil', ['name' => '', 'nif' => '123456780'])
            ->assertRedirect('/perfil')
            ->assertSessionHasErrors(['name', 'nif']);
    }
}
