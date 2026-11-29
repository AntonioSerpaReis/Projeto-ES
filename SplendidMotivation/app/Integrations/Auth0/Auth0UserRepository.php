<?php

namespace App\Integrations\Auth0;

use App\Models\User;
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
     * Sessão do browser. O SDK chama isto em dois momentos:
     * - no /callback, com as claims do ID token ("sub", "email"...): cria ou atualiza o utilizador;
     * - nos pedidos seguintes, com o que guardou na sessão, que é o nosso próprio User serializado
     *   ("auth0_id", sem "sub"): aí basta encontrá-lo pelo auth0_id.
     */
    public function fromSession(array $user): ?Authenticatable
    {
        if (! isset($user['sub']) && isset($user['auth0_id'])) {
            return User::where('auth0_id', $user['auth0_id'])->first();
        }

        return $this->sync->syncFromClaims($user);
    }
}
