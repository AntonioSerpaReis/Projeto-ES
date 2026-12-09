<?php

namespace App\Contracts;

use App\Exceptions\Utilizadores\Auth0ManagementException;
use App\Models\User;

/**
 * Operações sobre a conta do utilizador no Auth0 (fornecedor de identidade).
 * Implementação real em App\Integrations\Auth0Management; nos testes é sempre mockada.
 */
interface Auth0Management
{
    /**
     * Pede ao Auth0 que envie o email de redefinição de password (contas email + password).
     *
     * @throws Auth0ManagementException
     */
    public function sendPasswordChangeEmail(User $user): void;

    /**
     * Define o papel no Auth0 (roles admin/staff; "user" = sem role), para valer no próximo login.
     *
     * @param  'admin'|'staff'|'user'  $role
     *
     * @throws Auth0ManagementException
     */
    public function setRole(User $user, string $role): void;

    /**
     * Bloqueia (conta desativada) ou desbloqueia (reativada) o login no Auth0.
     *
     * @throws Auth0ManagementException
     */
    public function setBlocked(User $user, bool $blocked): void;

    /**
     * Apaga a conta no Auth0 (remoção definitiva pelo Admin). Se já não existir, não faz nada.
     *
     * @throws Auth0ManagementException
     */
    public function deleteUser(User $user): void;
}
