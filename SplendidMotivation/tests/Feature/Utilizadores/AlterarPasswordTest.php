<?php

namespace Tests\Feature\Utilizadores;

use App\Contracts\Auth0Management;
use App\Exceptions\Utilizadores\Auth0ManagementException;
use App\Integrations\Auth0Management\Auth0ManagementClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Tests\TestCase;

class AlterarPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_says_if_password_can_be_changed(): void
    {
        $this->actingAs(User::factory()->create(['auth0_id' => 'auth0|abc']))
            ->get('/perfil')
            ->assertInertia(fn (Assert $page) => $page
                ->where('security.login_provider', 'auth0')
                ->where('security.can_change_password', true));

        $this->actingAs(User::factory()->create(['auth0_id' => 'google-oauth2|123']))
            ->get('/perfil')
            ->assertInertia(fn (Assert $page) => $page
                ->where('security.login_provider', 'google-oauth2')
                ->where('security.can_change_password', false));
    }

    public function test_sends_password_change_email_through_auth0(): void
    {
        $user = User::factory()->create(['auth0_id' => 'auth0|abc', 'email' => 'ana@example.com']);
        $this->mock(Auth0Management::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('sendPasswordChangeEmail')->once()->withArgs(fn ($u) => $u->is($user)));

        $this->actingAs($user)
            ->from('/perfil')
            ->post('/perfil/password')
            ->assertRedirect('/perfil')
            ->assertSessionHas('success', 'Enviámos um email para ana@example.com com o link para alterares a password.');
    }

    public function test_social_login_accounts_cannot_change_password_here(): void
    {
        $user = User::factory()->create(['auth0_id' => 'google-oauth2|123']);
        $this->mock(Auth0Management::class, fn (MockInterface $mock) => $mock->shouldNotReceive('sendPasswordChangeEmail'));

        $this->actingAs($user)->post('/perfil/password')->assertSessionHas('error');
    }

    public function test_auth0_failure_shows_message_instead_of_error_page(): void
    {
        $user = User::factory()->create(['auth0_id' => 'auth0|abc']);
        $this->mock(Auth0Management::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('sendPasswordChangeEmail')->andThrow(new Auth0ManagementException('timeout')));

        $this->actingAs($user)
            ->post('/perfil/password')
            ->assertRedirect()
            ->assertSessionHas('error', 'Não foi possível enviar o email agora. Tenta novamente mais tarde.');
    }

    public function test_is_rate_limited(): void
    {
        $user = User::factory()->create(['auth0_id' => 'auth0|abc']);
        $this->mock(Auth0Management::class, fn (MockInterface $mock) => $mock->shouldReceive('sendPasswordChangeEmail'));

        foreach (range(1, 3) as $i) {
            $this->actingAs($user)->post('/perfil/password')->assertRedirect();
        }

        $this->actingAs($user)->post('/perfil/password')->assertStatus(429);
    }

    public function test_client_calls_auth0_change_password_endpoint(): void
    {
        Http::fake(['https://tenant.eu.auth0.com/dbconnections/change_password' => Http::response('We\'ve just sent you an email.')]);
        $client = new Auth0ManagementClient('tenant.eu.auth0.com', 'client-123', 'Username-Password-Authentication');

        $client->sendPasswordChangeEmail(User::factory()->make(['email' => 'ana@example.com']));

        Http::assertSent(fn (Request $request) => $request->url() === 'https://tenant.eu.auth0.com/dbconnections/change_password'
            && $request['client_id'] === 'client-123'
            && $request['email'] === 'ana@example.com'
            && $request['connection'] === 'Username-Password-Authentication');
    }

    public function test_client_throws_when_auth0_rejects(): void
    {
        Http::fake(['*' => Http::response(['error' => 'bad.connection'], 400)]);
        $client = new Auth0ManagementClient('tenant.eu.auth0.com', 'client-123', 'Errada');

        $this->expectException(Auth0ManagementException::class);

        $client->sendPasswordChangeEmail(User::factory()->make());
    }
}
