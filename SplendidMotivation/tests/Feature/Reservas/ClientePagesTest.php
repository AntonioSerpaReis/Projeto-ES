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

    public static function pages(): array
    {
        return [
            'carrinho' => ['/carrinho', 'Cliente/Carrinho', 'cart.items'],
            'checkout' => ['/checkout', 'Cliente/Checkout', 'cart.items'],
            'pagamento' => ['/checkout/pagamento', 'Cliente/Pagamento', 'cart.totals'],
            'confirmado' => ['/checkout/confirmado', 'Cliente/PedidoConfirmado', 'order'],
            'historico' => ['/reservas', 'Cliente/Historico', 'reservations'],
            'fatura' => ['/reservas/418/fatura', 'Cliente/Fatura', 'order.items'],
            'notificacoes' => ['/notificacoes', 'Cliente/Notificacoes', 'notifications'],
            'orcamento' => ['/orcamento', 'Cliente/Orcamento', 'proposal'],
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

    #[DataProvider('pages')]
    public function test_guest_is_redirected_to_login(string $url): void
    {
        $this->get($url)->assertRedirect(route('login'));
    }

    #[DataProvider('pages')]
    public function test_staff_and_admin_get_403(string $url): void
    {
        $this->actingAs(User::factory()->staff()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertForbidden();
    }

    public function test_cart_totals_are_calculated_on_the_server(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/carrinho')
            ->assertInertia(fn (Assert $page) => $page
                ->where('cart.items.0.subtotal', 720) // €120 × 3 dias × 2 un.
                ->where('cart.totals.subtotal', 1905)
                ->where('cart.totals.vat', 438.15)
                ->where('cart.totals.total', 2643.15));
    }

    public function test_unknown_invoice_is_404(): void
    {
        $this->actingAs(User::factory()->create())->get('/reservas/9999/fatura')->assertNotFound();
    }
}
