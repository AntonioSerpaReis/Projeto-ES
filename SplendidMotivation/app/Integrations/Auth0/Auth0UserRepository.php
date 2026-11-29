<?php

namespace App\Integrations\Auth0;

use App\Services\Utilizadores\UserSyncService;
use Auth0\Laravel\UserRepositoryAbstract;
use Auth0\Laravel\UserRepositoryContract;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Liga o SDK do Auth0 ao nosso model User: o utilizador autenticado
 * (auth()->user()) é sempre um App\Models\User.
 */
class Auth0UserRepository extends UserRepositoryAbstract implements UserRepositoryContract
{
    public function __construct(private readonly UserSyncService $sync) {}

    /**
     * Pedidos com Bearer token (API externa).
     */
    public function fromAccessToken(array $user): ?Authenticatable
    {
        return $this->sync->findFromAccessToken($user);
    }

    /**
     * Sessão do browser (claims do ID token): cria ou atualiza o utilizador local.
     */
    public function fromSession(array $user): ?Authenticatable
    {
        return $this->sync->syncFromClaims($user);
    }
}
