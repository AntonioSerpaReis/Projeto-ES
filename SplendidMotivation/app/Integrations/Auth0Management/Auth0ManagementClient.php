<?php

namespace App\Integrations\Auth0Management;

use App\Contracts\Auth0Management;
use App\Exceptions\Utilizadores\Auth0ManagementException;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP para o Auth0:
 * - Authentication API (change_password): usa o Client ID da aplicação do site;
 * - Management API v2 (roles, bloqueio): usa a aplicação Machine-to-Machine (AUTH0_MANAGEMENT_*).
 */
class Auth0ManagementClient implements Auth0Management
{
    /** Roles do Auth0 que correspondem a papéis da app ("user" = nenhum). */
    private const MANAGED_ROLES = ['admin', 'staff'];

    public function __construct(
        private readonly string $domain,
        private readonly string $clientId,
        private readonly string $databaseConnection,
        private readonly ?string $managementClientId = null,
        private readonly ?string $managementClientSecret = null,
    ) {}

    public function sendPasswordChangeEmail(User $user): void
    {
        $response = $this->send(fn () => Http::timeout(10)->asJson()->post("https://{$this->domain}/dbconnections/change_password", [
            'client_id' => $this->clientId,
            'email' => $user->email,
            'connection' => $this->databaseConnection,
        ]));

        $this->ensureOk($response, 'change_password');
    }

    public function setRole(User $user, string $role): void
    {
        if (! $user->auth0_id) {
            return; // conta local sem Auth0 (ex.: seeder)
        }

        $roleIds = $this->roleIds();
        $userPath = '/api/v2/users/'.rawurlencode($user->auth0_id).'/roles';

        $this->ensureOk(
            $this->send(fn () => $this->management()->delete($userPath, ['roles' => array_values($roleIds)])),
            'remover roles',
        );

        if ($role !== 'user') {
            if (! isset($roleIds[$role])) {
                throw new Auth0ManagementException(
                    "O role \"{$role}\" não existe no Auth0 (User Management > Roles).",
                    Auth0ManagementException::ROLE_MISSING,
                    $role,
                );
            }

            $this->ensureOk(
                $this->send(fn () => $this->management()->post($userPath, ['roles' => [$roleIds[$role]]])),
                'atribuir role',
            );
        }
    }

    public function setBlocked(User $user, bool $blocked): void
    {
        if (! $user->auth0_id) {
            return;
        }

        $this->ensureOk(
            $this->send(fn () => $this->management()->patch('/api/v2/users/'.rawurlencode($user->auth0_id), ['blocked' => $blocked])),
            $blocked ? 'bloquear' : 'desbloquear',
        );
    }

    public function deleteUser(User $user): void
    {
        if (! $user->auth0_id) {
            return; // conta local sem Auth0 (ex.: seeder)
        }

        $response = $this->send(fn () => $this->management()->delete('/api/v2/users/'.rawurlencode($user->auth0_id)));

        if ($response->status() === 404) {
            return; // já não existe no Auth0
        }

        $this->ensureOk($response, 'apagar utilizador');
    }

    /**
     * IDs dos roles admin/staff no tenant (em cache 1 h).
     *
     * @return array<string, string> nome => id
     */
    private function roleIds(): array
    {
        return Cache::remember("auth0.roles.{$this->domain}", 3600, function () {
            $response = $this->send(fn () => $this->management()->get('/api/v2/roles', ['per_page' => 100]));
            $this->ensureOk($response, 'listar roles');

            return collect($response->json())
                ->whereIn('name', self::MANAGED_ROLES)
                ->pluck('id', 'name')
                ->all();
        });
    }

    private function management(): PendingRequest
    {
        return Http::timeout(10)
            ->baseUrl("https://{$this->domain}")
            ->withToken($this->managementToken())
            ->asJson();
    }

    /**
     * Token M2M (client credentials) em cache até pouco antes de expirar.
     */
    private function managementToken(): string
    {
        if (! $this->managementClientId || ! $this->managementClientSecret) {
            throw new Auth0ManagementException(
                'A aplicação Machine-to-Machine do Auth0 não está configurada (AUTH0_MANAGEMENT_CLIENT_ID/SECRET).',
                Auth0ManagementException::NOT_CONFIGURED,
            );
        }

        $key = $this->tokenKey();

        if ($token = Cache::get($key)) {
            return $token;
        }

        $response = $this->send(fn () => Http::timeout(10)->asJson()->post("https://{$this->domain}/oauth/token", [
            'grant_type' => 'client_credentials',
            'client_id' => $this->managementClientId,
            'client_secret' => $this->managementClientSecret,
            'audience' => "https://{$this->domain}/api/v2/",
        ]));
        $this->ensureOk($response, 'token M2M');

        $token = (string) $response->json('access_token');
        Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }

    private function send(callable $request): Response
    {
        try {
            $response = $request();

            // Token em cache emitido antes de se darem novas permissões à app M2M (ou revogado):
            // descarta-o e repete uma vez com um token novo, que já traz as permissões atuais.
            if ($this->isStaleToken($response) && Cache::has($this->tokenKey())) {
                Cache::forget($this->tokenKey());
                $response = $request();
            }

            return $response;
        } catch (ConnectionException $e) {
            throw new Auth0ManagementException('Auth0 indisponível: '.$e->getMessage(), Auth0ManagementException::UNAVAILABLE, previous: $e);
        }
    }

    private function isStaleToken(Response $response): bool
    {
        return $response->status() === 401
            || ($response->status() === 403 && $response->json('errorCode') === 'insufficient_scope');
    }

    private function tokenKey(): string
    {
        return "auth0.management_token.{$this->domain}";
    }

    private function ensureOk(Response $response, string $operation): void
    {
        if ($response->failed()) {
            $reason = match (true) {
                in_array($response->status(), [401, 403], true) => Auth0ManagementException::NOT_AUTHORIZED,
                $response->serverError() => Auth0ManagementException::UNAVAILABLE,
                default => Auth0ManagementException::REJECTED,
            };

            throw new Auth0ManagementException("Auth0 recusou {$operation} ({$response->status()}): {$response->body()}", $reason);
        }
    }
}
