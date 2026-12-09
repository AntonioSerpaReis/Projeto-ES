<?php

namespace Tests\Feature\Utilizadores;

use App\Exceptions\Utilizadores\Auth0ManagementException;
use App\Integrations\Auth0Management\Auth0ManagementClient;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Auth0ManagementClientTest extends TestCase
{
    private const DOMAIN = 'tenant.eu.auth0.com';

    private function client(?string $m2mId = 'm2m-id', ?string $m2mSecret = 'm2m-secret'): Auth0ManagementClient
    {
        return new Auth0ManagementClient(self::DOMAIN, 'web-client', 'Username-Password-Authentication', $m2mId, $m2mSecret);
    }

    private function fakeAuth0(): void
    {
        Http::fake([
            self::DOMAIN.'/oauth/token' => Http::response(['access_token' => 'tok-123', 'expires_in' => 86400]),
            self::DOMAIN.'/api/v2/roles*' => Http::response([
                ['id' => 'rol_admin', 'name' => 'admin'],
                ['id' => 'rol_staff', 'name' => 'staff'],
                ['id' => 'rol_outro', 'name' => 'outro'],
            ]),
            self::DOMAIN.'/api/v2/users/*' => Http::response(null, 204),
        ]);
    }

    private function user(): User
    {
        return User::factory()->make(['auth0_id' => 'auth0|abc']);
    }

    public function test_set_role_staff_removes_managed_roles_then_assigns_staff(): void
    {
        $this->fakeAuth0();

        $this->client()->setRole($this->user(), 'staff');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://'.self::DOMAIN.'/oauth/token'
            && $r['grant_type'] === 'client_credentials'
            && $r['client_id'] === 'm2m-id'
            && $r['audience'] === 'https://'.self::DOMAIN.'/api/v2/');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE'
            && $r->url() === 'https://'.self::DOMAIN.'/api/v2/users/auth0%7Cabc/roles'
            && $r['roles'] === ['rol_admin', 'rol_staff']
            && $r->hasHeader('Authorization', 'Bearer tok-123'));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === 'https://'.self::DOMAIN.'/api/v2/users/auth0%7Cabc/roles'
            && $r['roles'] === ['rol_staff']);
    }

    public function test_set_role_user_only_removes_roles(): void
    {
        $this->fakeAuth0();

        $this->client()->setRole($this->user(), 'user');

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE');
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST' && str_contains($r->url(), '/roles'));
    }

    public function test_management_token_is_cached(): void
    {
        $this->fakeAuth0();

        $this->client()->setBlocked($this->user(), true);
        $this->client()->setBlocked($this->user(), false);

        Http::assertSentCount(3); // 1 token + 2 PATCH
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH'
            && $r->url() === 'https://'.self::DOMAIN.'/api/v2/users/auth0%7Cabc'
            && $r['blocked'] === true);
    }

    public function test_users_without_auth0_id_are_skipped(): void
    {
        Http::fake();

        $this->client()->setRole(User::factory()->make(['auth0_id' => null]), 'admin');

        Http::assertNothingSent();
    }

    public function test_throws_when_m2m_is_not_configured(): void
    {
        Http::fake();

        $this->expectException(Auth0ManagementException::class);
        $this->expectExceptionMessage('Machine-to-Machine');

        $this->client(null, null)->setRole($this->user(), 'admin');
    }

    public function test_throws_when_auth0_rejects(): void
    {
        Http::fake([
            self::DOMAIN.'/oauth/token' => Http::response(['error' => 'access_denied'], 401),
        ]);

        $this->expectException(Auth0ManagementException::class);

        $this->client()->setBlocked($this->user(), true);
    }

    public function test_delete_user_calls_management_api_and_ignores_404(): void
    {
        $this->fakeAuth0();

        $this->client()->deleteUser($this->user());

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE'
            && $r->url() === 'https://'.self::DOMAIN.'/api/v2/users/auth0%7Cabc');

        Http::fake([
            self::DOMAIN.'/oauth/token' => Http::response(['access_token' => 'tok-123', 'expires_in' => 86400]),
            self::DOMAIN.'/api/v2/users/*' => Http::response(['message' => 'not found'], 404),
        ]);
        $this->client()->deleteUser($this->user()); // já não existe no Auth0: não falha
        $this->addToAssertionCount(1);
    }

    public function test_stale_cached_token_without_new_scope_is_renewed_once(): void
    {
        // Token antigo em cache (emitido antes de se dar delete:users à app M2M).
        Cache::put('auth0.management_token.'.self::DOMAIN, 'tok-antigo', 3600);

        Http::fake([
            self::DOMAIN.'/oauth/token' => Http::response(['access_token' => 'tok-novo', 'expires_in' => 86400]),
            self::DOMAIN.'/api/v2/users/*' => Http::sequence()
                ->push(['statusCode' => 403, 'errorCode' => 'insufficient_scope'], 403)
                ->push(null, 204),
        ]);

        $this->client()->deleteUser($this->user());

        $deletes = Http::recorded(fn (Request $r) => $r->method() === 'DELETE')->values();
        $this->assertCount(2, $deletes);
        $this->assertSame('Bearer tok-antigo', $deletes[0][0]->header('Authorization')[0]);
        $this->assertSame('Bearer tok-novo', $deletes[1][0]->header('Authorization')[0]);
    }

    public function test_insufficient_scope_with_fresh_token_still_fails(): void
    {
        Http::fake([
            self::DOMAIN.'/oauth/token' => Http::response(['access_token' => 'tok-novo', 'expires_in' => 86400]),
            self::DOMAIN.'/api/v2/users/*' => Http::response(['errorCode' => 'insufficient_scope'], 403),
        ]);

        $this->assertSame(
            Auth0ManagementException::NOT_AUTHORIZED,
            $this->reasonOf(fn () => $this->client()->deleteUser($this->user())),
        );
    }

    private function reasonOf(callable $call): ?string
    {
        try {
            $call();
        } catch (Auth0ManagementException $e) {
            return $e->reason;
        }

        return null;
    }

    public function test_classifies_the_failure_reason(): void
    {
        $this->assertSame(
            Auth0ManagementException::NOT_CONFIGURED,
            $this->reasonOf(fn () => $this->client(null, null)->setRole($this->user(), 'admin')),
        );

        // App M2M sem "client grant" na Management API (o erro real do Auth0 é 403 access_denied).
        Http::fake([self::DOMAIN.'/oauth/token' => Http::response(['error' => 'access_denied'], 403)]);
        $this->assertSame(
            Auth0ManagementException::NOT_AUTHORIZED,
            $this->reasonOf(fn () => $this->client()->setRole($this->user(), 'admin')),
        );
    }

    public function test_classifies_missing_role(): void
    {
        Http::fake([
            self::DOMAIN.'/oauth/token' => Http::response(['access_token' => 'tok-123', 'expires_in' => 86400]),
            self::DOMAIN.'/api/v2/roles*' => Http::response([['id' => 'rol_admin', 'name' => 'admin']]),
            self::DOMAIN.'/api/v2/users/*' => Http::response(null, 204),
        ]);

        try {
            $this->client()->setRole($this->user(), 'staff');
            $this->fail('Devia ter lançado Auth0ManagementException.');
        } catch (Auth0ManagementException $e) {
            $this->assertSame(Auth0ManagementException::ROLE_MISSING, $e->reason);
            $this->assertSame('staff', $e->role);
        }
    }
}
