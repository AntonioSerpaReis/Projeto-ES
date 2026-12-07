<?php

namespace Tests\Feature\Relatorios;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Área do Admin (/admin): só admin. Staff e cliente recebem 403; sem sessão vai para o login.
 */
class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return [
            'dashboard' => ['/admin', 'Admin/Dashboard', 'report.monthly_reservations'],
            'inventário' => ['/admin/inventario', 'Admin/Inventario', 'equipment'],
            'manutenção' => ['/admin/manutencao', 'Admin/Manutencao', 'items'],
            'relatórios' => ['/admin/relatorios', 'Admin/Relatorios', 'report.monthly_revenue'],
            'utilizadores' => ['/admin/utilizadores', 'Admin/Utilizadores', 'users.items'],
        ];
    }

    #[DataProvider('pages')]
    public function test_admin_sees_page(string $url, string $component, string $prop): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component)->has($prop));
    }

    #[DataProvider('pages')]
    public function test_staff_and_client_get_403(string $url): void
    {
        $this->actingAs(User::factory()->staff()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    #[DataProvider('pages')]
    public function test_guest_is_redirected_to_login(string $url): void
    {
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_utilizadores_uses_real_users_with_role_counts_and_filters(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Ana Admin', 'email' => 'admin@example.com']);
        User::factory()->staff()->create(['name' => 'Marta Costa', 'email' => 'marta@example.com']);
        // nomes e emails fixos: um nome aleatório do Faker pode conter "pedro" e baralhar a pesquisa
        User::factory()->create(['name' => 'Ana Ribeiro', 'email' => 'ana@example.com']);
        User::factory()->create(['name' => 'João Silva', 'email' => 'joao@example.com']);
        User::factory()->create(['name' => 'Pedro Lima', 'email' => 'pedro@example.com'])->delete(); // desativado também aparece

        $this->actingAs($admin)
            ->get('/admin/utilizadores')
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts', ['all' => 5, 'user' => 3, 'staff' => 1, 'admin' => 1])
                ->has('users.items', 5)
                ->missing('users.items.0.auth0_id'));

        $this->actingAs($admin)
            ->get('/admin/utilizadores?role=staff')
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.items', 1)
                ->where('users.items.0.name', 'Marta Costa')
                ->where('filters.role', 'staff'));

        $this->actingAs($admin)
            ->get('/admin/utilizadores?search=pedro')
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.items', 1)
                ->where('users.items.0.name', 'Pedro Lima')
                ->whereNot('users.items.0.deleted_at', null));
    }

    public function test_utilizadores_rejects_invalid_role_filter(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/utilizadores?role=root')
            ->assertSessionHasErrors('role');
    }
}
