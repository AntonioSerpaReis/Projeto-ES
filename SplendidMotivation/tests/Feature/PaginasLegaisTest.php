<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Termos e Condições e Política de Privacidade: públicas (rodapé e Completar perfil).
 */
class PaginasLegaisTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_pages_are_public(): void
    {
        $this->get('/termos')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Publico/Termos'));
        $this->get('/privacidade')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Publico/Privacidade'));

        // Também com sessão iniciada (o cliente lê-as antes de aceitar no Completar perfil).
        $this->actingAs(User::factory()->create())->get('/termos')->assertOk();

        // Perfil por completar: abre os textos (não é enviado para /completar-perfil), mas o resto continua bloqueado.
        $incomplete = User::factory()->create(['nif' => null, 'phone' => null, 'terms_accepted_at' => null]);
        $this->actingAs($incomplete)->get('/privacidade')->assertOk();
        $this->actingAs($incomplete)->get('/carrinho')->assertRedirect('/completar-perfil');
    }
}
