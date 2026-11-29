<?php

namespace App\Services\Utilizadores;

use App\Events\Utilizadores\UserRegistered;
use App\Models\User;

/**
 * Mantém a tabela users sincronizada com o Auth0.
 *
 * O Auth0 é a fonte de verdade da identidade (nome, email, papel); a tabela local
 * guarda o resto do perfil (NIF, telefone, morada, preferências) e é a chave
 * estrangeira das outras tabelas.
 */
class UserSyncService
{
    public const ROLES = ['admin', 'staff', 'user'];

    /**
     * Cria ou atualiza o utilizador local a partir das claims do ID token.
     * Devolve null se a conta estiver desativada ou não puder ser associada com segurança.
     *
     * @param  array<string, mixed>  $claims
     */
    public function syncFromClaims(array $claims): ?User
    {
        $auth0Id = $claims['sub'] ?? null;

        if (! is_string($auth0Id) || $auth0Id === '') {
            return null;
        }

        $user = User::withTrashed()->where('auth0_id', $auth0Id)->first()
            ?? $this->findLinkableByEmail($claims);

        if ($user?->trashed()) {
            return null;
        }

        $email = $claims['email'] ?? $user?->email;

        if ($user === null && User::withTrashed()->where('email', $email)->exists()) {
            // Email já usado por outra conta e não verificado: não associamos automaticamente.
            return null;
        }

        $user ??= new User;

        // Email e papel vêm sempre do Auth0; o nome e a foto só na criação
        // (depois pertencem ao perfil local, editável na página Perfil).
        $user->fill([
            'auth0_id' => $auth0Id,
            'email' => $email,
            'role' => $this->roleFromClaims($claims),
        ]);

        if (($claims['email_verified'] ?? false) === true && $user->email_verified_at === null) {
            $user->email_verified_at = now();
        }

        if (! $user->exists) {
            $user->name = $claims['name'] ?? $email;
            $user->avatar_url = $claims['picture'] ?? null;
        }

        $created = ! $user->exists;

        if ($user->isDirty()) {
            $user->save();
        }

        if ($created) {
            UserRegistered::dispatch($user);
        }

        return $user;
    }

    /**
     * Para pedidos com Bearer token: só aceita utilizadores que já existem e estão ativos.
     *
     * @param  array<string, mixed>  $claims
     */
    public function findFromAccessToken(array $claims): ?User
    {
        $auth0Id = $claims['sub'] ?? null;

        if (! is_string($auth0Id) || $auth0Id === '') {
            return null;
        }

        return User::where('auth0_id', $auth0Id)->first();
    }

    /**
     * Papel a partir do claim configurado (Auth0 Action Post Login). Sem papel = user.
     *
     * @param  array<string, mixed>  $claims
     */
    public function roleFromClaims(array $claims): string
    {
        $roles = (array) ($claims[config('services.auth0.roles_claim')] ?? []);

        foreach (['admin', 'staff'] as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }

        return 'user';
    }

    /**
     * Associa uma conta local já existente (ex.: criada pelo seeder) só se o email estiver verificado no Auth0.
     *
     * @param  array<string, mixed>  $claims
     */
    private function findLinkableByEmail(array $claims): ?User
    {
        if (($claims['email_verified'] ?? false) !== true || empty($claims['email'])) {
            return null;
        }

        return User::withTrashed()
            ->where('email', $claims['email'])
            ->whereNull('auth0_id')
            ->first();
    }
}
