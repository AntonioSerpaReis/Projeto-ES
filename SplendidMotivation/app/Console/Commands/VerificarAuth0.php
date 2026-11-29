<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Verifica a configuração do Auth0 sem fazer login: variáveis, domínio,
 * credenciais da aplicação e API (audience). Guia em docs/auth0-setup.md.
 */
class VerificarAuth0 extends Command
{
    protected $signature = 'auth0:verificar';

    protected $description = 'Verifica se o Auth0 está bem configurado no .env e no tenant';

    private const PLACEHOLDERS = ['', 'o-teu-tenant.eu.auth0.com', 'por-configurar'];

    private bool $ok = true;

    public function handle(): int
    {
        $domain = (string) env('AUTH0_DOMAIN');
        $clientId = (string) env('AUTH0_CLIENT_ID');
        $clientSecret = (string) env('AUTH0_CLIENT_SECRET');
        $audience = (string) env('AUTH0_AUDIENCE');

        $this->components->info('1. Variáveis no .env');
        foreach (compact('domain', 'clientId', 'clientSecret', 'audience') as $name => $value) {
            $this->check(! in_array($value, self::PLACEHOLDERS, true), "AUTH0_{$this->envName($name)} preenchido");
        }

        if (! $this->ok) {
            return $this->finish();
        }

        $this->components->info('2. Domínio do tenant');
        try {
            $discovery = Http::timeout(10)->get("https://{$domain}/.well-known/openid-configuration");
            $this->check(
                $discovery->ok() && $discovery->json('issuer') === "https://{$domain}/",
                "https://{$domain} responde (OIDC discovery)",
                'Confirma o AUTH0_DOMAIN em Applications > a tua app > Settings > Domain.',
            );
        } catch (ConnectionException) {
            $this->check(false, "https://{$domain} responde", 'Domínio inexistente ou sem rede a partir do contentor.');

            return $this->finish();
        }

        $this->components->info('3. Credenciais da aplicação e API');
        $token = Http::timeout(10)->asJson()->post("https://{$domain}/oauth/token", [
            'grant_type' => 'client_credentials',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'audience' => $audience,
        ]);
        $this->interpretTokenResponse($token->status(), (string) $token->json('error'), (string) $token->json('error_description'), $audience);

        $this->components->info('4. Configura na aplicação do Auth0 (Settings > Application URIs)');
        $appUrl = rtrim((string) config('app.url'), '/');
        $this->components->twoColumnDetail('Allowed Callback URLs', "{$appUrl}/callback");
        $this->components->twoColumnDetail('Allowed Logout URLs', $appUrl);
        $this->components->twoColumnDetail('Allowed Web Origins', $appUrl);
        $this->components->twoColumnDetail('Claim dos papéis (Action Post Login)', (string) config('services.auth0.roles_claim'));

        $this->checkManagementApi($domain);

        return $this->finish();
    }

    /**
     * 5. Aplicação Machine-to-Machine (Management API): usada pelo Admin para mudar papéis e desativar contas.
     */
    private function checkManagementApi(string $domain): void
    {
        $this->components->info('5. Aplicação Machine-to-Machine (Management API)');

        $id = (string) env('AUTH0_MANAGEMENT_CLIENT_ID');
        $secret = (string) env('AUTH0_MANAGEMENT_CLIENT_SECRET');

        if ($id === '' || $secret === '') {
            $this->components->twoColumnDetail(
                'AUTH0_MANAGEMENT_CLIENT_ID/SECRET',
                '<fg=yellow>por configurar</> (só é preciso para o Admin mudar papéis)',
            );

            return;
        }

        $token = Http::timeout(10)->asJson()->post("https://{$domain}/oauth/token", [
            'grant_type' => 'client_credentials',
            'client_id' => $id,
            'client_secret' => $secret,
            'audience' => "https://{$domain}/api/v2/",
        ]);

        if (! $token->ok()) {
            $this->check(false, 'Token da Management API', 'Autoriza a aplicação M2M na "Auth0 Management API" (APIs > Auth0 Management API > Machine to Machine Applications) e confirma o Client ID/Secret.');

            return;
        }

        $this->check(true, 'Token da Management API');

        $roles = Http::timeout(10)->withToken((string) $token->json('access_token'))
            ->get("https://{$domain}/api/v2/roles", ['per_page' => 100]);

        if (! $roles->ok()) {
            $this->check(false, 'Permissão read:roles', 'Dá à aplicação M2M os scopes read:users update:users read:roles create:role_members delete:role_members.');

            return;
        }

        $names = collect($roles->json())->pluck('name');
        foreach (['admin', 'staff'] as $role) {
            $this->check($names->contains($role), "Role \"{$role}\" existe", 'Cria-o em User Management > Roles.');
        }
    }

    /**
     * O Auth0 valida primeiro o cliente (id/secret) e só depois o grant e o audience,
     * por isso o erro devolvido diz até onde a configuração está certa.
     */
    private function interpretTokenResponse(int $status, string $error, string $description, string $audience): void
    {
        if ($status === 200) {
            $this->check(true, 'Client ID e Client Secret corretos');
            $this->check(true, "API {$audience} existe e a aplicação tem acesso");

            return;
        }

        if ($error === 'invalid_client' || ($error === 'access_denied' && str_contains($description, 'Unauthorized'))) {
            $this->check(false, 'Client ID e Client Secret corretos', 'Copia de novo o Client ID e o Client Secret da aplicação Regular Web Application.');

            return;
        }

        $this->check(true, 'Client ID e Client Secret corretos');

        if (str_contains($description, 'Service not found')) {
            $this->check(false, "API {$audience} existe", 'Cria a API em Applications > APIs com este Identifier (ou corrige o AUTH0_AUDIENCE).');

            return;
        }

        // unauthorized_client: a Regular Web App não usa client_credentials — normal, não dá para testar o audience daqui.
        $this->components->twoColumnDetail(
            "API {$audience}",
            '<fg=yellow>não verificável com esta aplicação</> (confirma em Applications > APIs)',
        );
    }

    private function check(bool $passed, string $label, ?string $hint = null): void
    {
        $this->components->twoColumnDetail($label, $passed ? '<fg=green>OK</>' : '<fg=red>FALHA</>');

        if (! $passed) {
            $this->ok = false;

            if ($hint !== null) {
                $this->components->bulletList([$hint]);
            }
        }
    }

    private function envName(string $camel): string
    {
        return strtoupper(preg_replace('/(?<!^)[A-Z]/', '_$0', $camel));
    }

    private function finish(): int
    {
        if ($this->ok) {
            $this->components->success('Configuração do Auth0 OK. Experimenta o login em '.config('app.url').'/login');

            return self::SUCCESS;
        }

        $this->components->error('Há problemas na configuração do Auth0 (ver acima e docs/auth0-setup.md).');

        return self::FAILURE;
    }
}
