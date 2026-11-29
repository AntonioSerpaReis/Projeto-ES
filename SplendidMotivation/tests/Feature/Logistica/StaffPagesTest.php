<?php

namespace Tests\Feature\Logistica;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Área do Staff (/ops): staff e admin entram, o cliente recebe 403, sem sessão vai para o login.
 */
class StaffPagesTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return [
            'levantamentos' => ['/ops/levantamentos', 'Staff/Levantamentos', 'pickups'],
            'registar levantamento' => ['/ops/levantamentos/424', 'Staff/RegistarLevantamento', 'pickup.items'],
            'registar devolução' => ['/ops/devolucoes/388', 'Staff/RegistarDevolucao', 'devolution.items'],
            'entregas' => ['/ops/entregas', 'Staff/Entregas', 'stops'],
            'entrega em curso' => ['/ops/entregas/418', 'Staff/EntregaEmCurso', 'delivery.directions'],
            'notificações' => ['/ops/notificacoes', 'Staff/Notificacoes', 'notifications'],
        ];
    }

    #[DataProvider('pages')]
    public function test_staff_sees_page(string $url, string $component, string $prop): void
    {
        $this->actingAs(User::factory()->staff()->create())
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component)->has($prop));
    }

    #[DataProvider('pages')]
    public function test_admin_also_sees_page(string $url, string $component): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component));
    }

    #[DataProvider('pages')]
    public function test_client_gets_403(string $url): void
    {
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    #[DataProvider('pages')]
    public function test_guest_is_redirected_to_login(string $url): void
    {
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_unknown_ids_are_404(): void
    {
        $staff = User::factory()->staff()->create();

        $this->actingAs($staff)->get('/ops/levantamentos/9999')->assertNotFound();
        $this->actingAs($staff)->get('/ops/devolucoes/9999')->assertNotFound();
        $this->actingAs($staff)->get('/ops/entregas/9999')->assertNotFound();
    }
}
