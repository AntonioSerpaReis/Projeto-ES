<?php

namespace App\Contracts;

use App\Exceptions\Auth0ManagementException;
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
}
