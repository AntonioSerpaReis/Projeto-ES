<?php

namespace Tests\Feature\Pagamentos;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Página Métodos de pagamento (/metodos-pagamento → Cliente/MetodosPagamento). Os cartões vêm da API.
 */
class MetodosPagamentoPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_sees_the_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/metodos-pagamento')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Cliente/MetodosPagamento'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/metodos-pagamento')->assertRedirect();
    }

    public function test_staff_and_admin_get_403(): void
    {
        $this->actingAs(User::factory()->staff()->create())->get('/metodos-pagamento')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/metodos-pagamento')->assertForbidden();
    }
}
