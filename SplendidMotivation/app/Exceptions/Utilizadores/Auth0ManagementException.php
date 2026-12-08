<?php

namespace App\Exceptions\Utilizadores;

use RuntimeException;
use Throwable;

/**
 * Falha ao comunicar com o Auth0 (rede, credenciais ou pedido rejeitado).
 * O `reason` permite mostrar ao Admin uma mensagem que diz o que corrigir.
 */
class Auth0ManagementException extends RuntimeException
{
    /** Falta AUTH0_MANAGEMENT_CLIENT_ID/SECRET no .env. */
    public const NOT_CONFIGURED = 'not_configured';

    /** A app M2M não está autorizada na Management API ou faltam permissões (401/403). */
    public const NOT_AUTHORIZED = 'not_authorized';

    /** O role (admin/staff) não existe no tenant. */
    public const ROLE_MISSING = 'role_missing';

    /** Auth0 em baixo ou sem rede. */
    public const UNAVAILABLE = 'unavailable';

    /** Outro pedido recusado pelo Auth0. */
    public const REJECTED = 'rejected';

    public function __construct(
        string $message,
        public readonly string $reason = self::REJECTED,
        public readonly ?string $role = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
