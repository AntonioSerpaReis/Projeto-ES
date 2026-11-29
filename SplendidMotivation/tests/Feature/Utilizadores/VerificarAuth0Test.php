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

    public function test_m2m_step_is_optional_when_not_configured(): void
    {
        Http::fake([
            '*/.well-known/openid-configuration' => Http::response($this->discoveryOk()),
            '*/oauth/token' => Http::response(['error' => 'unauthorized_client', 'error_description' => 'not allowed'], 403),
        ]);

        $this->artisan('auth0:verificar')
            ->expectsOutputToContain('por configurar')
            ->assertSuccessful();
    }

    public function test_m2m_step_checks_token_and_roles(): void
    {
        $this->withM2mEnv(function () {
            Http::fake([
                '*/.well-known/openid-configuration' => Http::response($this->discoveryOk()),
                '*/oauth/token' => fn ($request) => $request['audience'] === 'https://'.self::DOMAIN.'/api/v2/'
                    ? Http::response(['access_token' => 'tok'])
                    : Http::response(['error' => 'unauthorized_client', 'error_description' => 'not allowed'], 403),
                '*/api/v2/roles*' => Http::response([['id' => 'r1', 'name' => 'admin']]),
            ]);

            $this->artisan('auth0:verificar')
                ->expectsOutputToContain('Token da Management API')
                ->expectsOutputToContain('Role "staff" existe')
                ->expectsOutputToContain('Cria-o em User Management > Roles')
                ->assertFailed();
        });
    }

    private function withM2mEnv(callable $test): void
    {
        foreach (['AUTH0_MANAGEMENT_CLIENT_ID' => 'm2m', 'AUTH0_MANAGEMENT_CLIENT_SECRET' => 'secret'] as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }

        try {
            $test();
        } finally {
            foreach (['AUTH0_MANAGEMENT_CLIENT_ID', 'AUTH0_MANAGEMENT_CLIENT_SECRET'] as $key) {
                putenv("{$key}=");
                $_ENV[$key] = $_SERVER[$key] = '';
            }
        }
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
