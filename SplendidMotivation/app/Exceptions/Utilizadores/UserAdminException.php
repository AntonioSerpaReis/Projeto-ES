<?php

namespace App\Exceptions\Utilizadores;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Operação de gestão de utilizadores recusada (409) ou dependente do Auth0 indisponível (503).
 * Renderiza-se como JSON { message } com o código HTTP correspondente.
 */
class UserAdminException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status = 409)
    {
        parent::__construct($message);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }

    public static function identityProviderUnavailable(): self
    {
        return new self(__('Não foi possível atualizar a conta no Auth0. Tenta novamente mais tarde.'), 503);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->status);
    }
}
