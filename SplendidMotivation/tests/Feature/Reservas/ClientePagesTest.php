<?php

namespace Tests\Feature\Reservas;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Páginas da área do cliente (só papel `user`): componente, props e restrição por papel.
 */
class ClientePagesTest extends TestCase
{
    use RefreshDatabase;

    /** Páginas que abrem sem dados (o checkout, o pagamento e a fatura testam-se em CheckoutPagesTest). */
    public static function pages(): array
    {
        return [
            'carrinho' => ['/carrinho', 'Cliente/Carrinho', 'cart.items'],
            'historico' => ['/reservas', 'Cliente/Historico', 'reservations'],
            'notificacoes' => ['/notificacoes', 'Cliente/Notificacoes', 'notifications'],
            'orcamento' => ['/orcamento', 'Cliente/Orcamento', 'greeting'],
        ];
    }

    /** Todas as páginas do cliente, para as regras de acesso. */
    public static function protectedPages(): array
    {
        return array_map(fn (array $page) => [$page[0]], self::pages()) + [
            'checkout' => ['/checkout'],
            'pagamento' => ['/checkout/pagamento'],
            'confirmado' => ['/checkout/confirmado'],
            'fatura' => ['/reservas/418/fatura'],
        ];
    }

    #[DataProvider('pages')]
    public function test_client_sees_page(string $url, string $component, string $prop): void
    {
        $this->actingAs(User::factory()->create())
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component)->has($prop));
    }

    #[DataProvider('protectedPages')]
    public function test_guest_is_redirected_to_login(string $url): void
    {
        $this->get($url)->assertRedirect(route('login'));
    }

    #[DataProvider('protectedPages')]
    public function test_staff_and_admin_get_403(string $url): void
    {
        $this->actingAs(User::factory()->staff()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertForbidden();
    }
}
