<?php

namespace Tests\Feature\Utilizadores;

use App\Events\Utilizadores\UserRegistered;
use App\Integrations\Auth0\Auth0UserRepository;
use App\Models\User;
use App\Services\Utilizadores\UserSyncService;
use Auth0\Laravel\Entities\CredentialEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Auth0LoginTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES_CLAIM = 'https://splendidmotivation.pt/roles';

    private function sync(): UserSyncService
    {
        return app(UserSyncService::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function claims(array $overrides = []): array
    {
        return array_merge([
            'sub' => 'auth0|abc123',
            'name' => 'Ana Silva',
            'email' => 'ana@example.com',
            'email_verified' => true,
            'picture' => 'https://example.com/ana.png',
        ], $overrides);
    }

    public function test_first_login_creates_local_user_and_dispatches_user_registered(): void
    {
        Event::fake([UserRegistered::class]);

        $user = $this->sync()->syncFromClaims($this->claims());

        $this->assertNotNull($user);
        $this->assertDatabaseHas('users', [
            'auth0_id' => 'auth0|abc123',
            'email' => 'ana@example.com',
            'name' => 'Ana Silva',
            'role' => 'user',
            'avatar_url' => 'https://example.com/ana.png',
        ]);
        $this->assertNotNull($user->email_verified_at);
        Event::assertDispatched(UserRegistered::class, fn ($e) => $e->user->is($user));
    }

    public function test_next_login_updates_email_and_role_but_keeps_local_name(): void
    {
        $existing = User::factory()->create([
            'auth0_id' => 'auth0|abc123',
            'name' => 'Nome editado no Perfil',
            'email' => 'antigo@example.com',
        ]);
        Event::fake([UserRegistered::class]);

        $user = $this->sync()->syncFromClaims($this->claims([self::ROLES_CLAIM => ['staff']]));

        $this->assertTrue($user->is($existing));
        $this->assertSame('Nome editado no Perfil', $user->name);
        $this->assertSame('ana@example.com', $user->email);
        $this->assertSame('staff', $user->role);
        $this->assertDatabaseCount('users', 1);
        Event::assertNotDispatched(UserRegistered::class);
    }

    public function test_role_comes_from_claim_with_admin_taking_precedence(): void
    {
        $this->assertSame('admin', $this->sync()->roleFromClaims([self::ROLES_CLAIM => ['staff', 'admin']]));
        $this->assertSame('staff', $this->sync()->roleFromClaims([self::ROLES_CLAIM => ['staff']]));
        $this->assertSame('user', $this->sync()->roleFromClaims([self::ROLES_CLAIM => ['outro']]));
        $this->assertSame('user', $this->sync()->roleFromClaims([]));
    }

    public function test_existing_account_is_linked_by_verified_email(): void
    {
        $seeded = User::factory()->create(['auth0_id' => null, 'email' => 'ana@example.com']);

        $user = $this->sync()->syncFromClaims($this->claims());

        $this->assertTrue($user->is($seeded));
        $this->assertSame('auth0|abc123', $user->fresh()->auth0_id);
    }

    public function test_existing_account_is_not_linked_by_unverified_email(): void
    {
        User::factory()->create(['auth0_id' => null, 'email' => 'ana@example.com']);

        $user = $this->sync()->syncFromClaims($this->claims(['email_verified' => false]));

        $this->assertNull($user);
        $this->assertDatabaseMissing('users', ['auth0_id' => 'auth0|abc123']);
    }

    public function test_deactivated_user_cannot_log_in(): void
    {
        User::factory()->create(['auth0_id' => 'auth0|abc123'])->delete();

        $this->assertNull($this->sync()->syncFromClaims($this->claims()));
    }

    public function test_claims_without_sub_are_rejected(): void
    {
        $this->assertNull($this->sync()->syncFromClaims(['email' => 'ana@example.com']));
    }

    public function test_session_restores_user_from_serialized_model(): void
    {
        $user = User::factory()->create(['auth0_id' => 'google-oauth2|123']);
        $repository = app(Auth0UserRepository::class);

        // Depois do /callback o SDK guarda na sessão o nosso User serializado (auth0_id, sem "sub").
        $this->assertTrue($repository->fromSession($user->toArray())->is($user));

        $user->delete();
        $this->assertNull($repository->fromSession($user->toArray()));
    }

    public function test_logged_in_session_is_recognised_on_the_next_request(): void
    {
        $user = User::factory()->create(['auth0_id' => 'google-oauth2|123']);

        // O que o CallbackController faz depois do login: guarda a credencial na sessão.
        auth()->guard('web')->login(CredentialEntity::create(user: $user, idToken: 'id-token'));
        $session = session()->all();
        auth()->forgetGuards();

        $this->withSession($session)
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.id', $user->id));
    }

    public function test_access_token_only_accepts_existing_users(): void
    {
        $user = User::factory()->create(['auth0_id' => 'auth0|abc123']);
        $repository = app(Auth0UserRepository::class);

        $this->assertTrue($repository->fromAccessToken(['sub' => 'auth0|abc123'])->is($user));
        $this->assertNull($repository->fromAccessToken(['sub' => 'auth0|desconhecido']));
        $this->assertDatabaseCount('users', 1);
    }

    public function test_login_redirects_to_auth0_universal_login(): void
    {
        $response = $this->get('/login');

        $response->assertRedirect();
        $this->assertStringStartsWith('https://splendid-test.eu.auth0.com/authorize', $response->headers->get('Location'));
        $this->assertStringNotContainsString('screen_hint', $response->headers->get('Location'));
        // O SDK precisa de um access token JWT na sessão: o login tem de pedir o audience da API.
        $this->assertStringContainsString(
            'audience='.urlencode('https://api.splendidmotivation.pt'),
            $response->headers->get('Location'),
        );
    }

    public function test_signup_link_opens_universal_login_on_signup_screen(): void
    {
        $response = $this->get('/login?screen_hint=signup');

        $this->assertStringContainsString('screen_hint=signup', $response->headers->get('Location'));
    }

    public function test_authenticated_user_is_shared_with_inertia_without_personal_data(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.id', $user->id)
                ->where('auth.user.role', 'user')
                ->missing('auth.user.nif')
                ->missing('auth.user.phone')
                ->missing('auth.user.address'));
    }
}
