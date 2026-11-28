<?php

namespace Tests\Feature\Utilizadores;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnsureRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'role:admin'])->get('/_teste/admin', fn () => 'ok');
        Route::middleware(['web', 'role:staff,admin'])->get('/_teste/ops', fn () => 'ok');
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function access(): array
    {
        return [
            'admin entra no admin' => ['admin', '/_teste/admin', 200],
            'staff não entra no admin' => ['staff', '/_teste/admin', 403],
            'cliente não entra no admin' => ['user', '/_teste/admin', 403],
            'staff entra no ops' => ['staff', '/_teste/ops', 200],
            'admin entra no ops' => ['admin', '/_teste/ops', 200],
            'cliente não entra no ops' => ['user', '/_teste/ops', 403],
        ];
    }

    #[DataProvider('access')]
    public function test_access_by_role(string $role, string $uri, int $status): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get($uri)->assertStatus($status);
    }

    public function test_guest_page_request_redirects_to_login(): void
    {
        $this->get('/_teste/admin')->assertRedirect(route('login'));
    }

    public function test_guest_json_request_gets_401(): void
    {
        $this->getJson('/_teste/admin')->assertUnauthorized();
    }

    public function test_insufficient_role_json_request_gets_403(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/_teste/admin')
            ->assertForbidden();
    }
}
