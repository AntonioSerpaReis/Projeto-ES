<?php

namespace Tests\Feature\Pagamentos;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Carrinho, checkout, pagamento e assistente de IA são só para clientes: Staff e Admin recebem 403
 * (antes de qualquer validação ou chamada a um gateway/LLM).
 */
class ClienteOnlyApiTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function routes(): array
    {
        return [
            'GET /carrinho' => ['get', '/api/v1/carrinho'],
            'POST /carrinho' => ['post', '/api/v1/carrinho'],
            'PATCH /carrinho/{id}' => ['patch', '/api/v1/carrinho/1'],
            'DELETE /carrinho/{id}' => ['delete', '/api/v1/carrinho/1'],
            'GET /checkout' => ['get', '/api/v1/checkout'],
            'POST /checkout' => ['post', '/api/v1/checkout'],
            'POST /checkout/pagamento' => ['post', '/api/v1/checkout/pagamento'],
            'GET /checkout/sucesso/{id}' => ['get', '/api/v1/checkout/sucesso/1'],
            'POST /assistente-ia/conversas' => ['post', '/api/v1/assistente-ia/conversas'],
            'POST /assistente-ia/adicionar-carrinho' => ['post', '/api/v1/assistente-ia/adicionar-carrinho'],
        ];
    }

    #[DataProvider('routes')]
    public function test_staff_and_admin_get_403(string $method, string $uri): void
    {
        foreach ([User::factory()->staff()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->json($method, $uri)->assertForbidden();
        }
    }

    #[DataProvider('routes')]
    public function test_guests_get_401(string $method, string $uri): void
    {
        $this->json($method, $uri)->assertUnauthorized();
    }
}
