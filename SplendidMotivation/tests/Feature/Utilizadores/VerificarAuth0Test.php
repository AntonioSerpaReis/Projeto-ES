<?php

namespace Tests\Feature\Utilizadores;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VerificarAuth0Test extends TestCase
{
    private const DOMAIN = 'splendid-test.eu.auth0.com';

    private function discoveryOk(): array
    {
        return ['issuer' => 'https://'.self::DOMAIN.'/'];
    }

    public function test_passes_when_credentials_are_valid(): void
    {
        Http::fake([
            '*/.well-known/openid-configuration' => Http::response($this->discoveryOk()),
            '*/oauth/token' => Http::response(['error' => 'unauthorized_client', 'error_description' => "Grant type 'client_credentials' not allowed for the client."], 403),
        ]);

        $this->artisan('auth0:verificar')
            ->expectsOutputToContain('Client ID e Client Secret corretos')
            ->expectsOutputToContain('/callback')
            ->assertSuccessful();
    }

    public function test_fails_with_wrong_client_secret(): void
    {
        Http::fake([
            '*/.well-known/openid-configuration' => Http::response($this->discoveryOk()),
            '*/oauth/token' => Http::response(['error' => 'access_denied', 'error_description' => 'Unauthorized'], 401),
        ]);

        $this->artisan('auth0:verificar')
            ->expectsOutputToContain('Copia de novo o Client ID e o Client Secret')
            ->assertFailed();
    }

    public function test_fails_when_api_audience_does_not_exist(): void
    {
        Http::fake([
            '*/.well-known/openid-configuration' => Http::response($this->discoveryOk()),
            '*/oauth/token' => Http::response(['error' => 'access_denied', 'error_description' => 'Service not found: https://api.splendidmotivation.pt'], 403),
        ]);

        $this->artisan('auth0:verificar')
            ->expectsOutputToContain('Cria a API em Applications > APIs')
            ->assertFailed();
    }

    public function test_fails_when_domain_is_wrong(): void
    {
        Http::fake([
            '*/.well-known/openid-configuration' => Http::response('Not found', 404),
            '*/oauth/token' => Http::response(['error' => 'access_denied', 'error_description' => 'Unauthorized'], 401),
        ]);

        $this->artisan('auth0:verificar')
            ->expectsOutputToContain('Confirma o AUTH0_DOMAIN')
            ->assertFailed();
    }
}
