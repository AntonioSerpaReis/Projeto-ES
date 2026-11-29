<?php

namespace App\Exceptions\Utilizadores;

use App\Exceptions\Auth0ManagementException;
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

    /**
     * Mensagem para o Admin a dizer o que corrigir no Auth0 (sem expor credenciais nem a resposta do Auth0).
     */
    public static function fromAuth0(Auth0ManagementException $e): self
    {
        $message = match ($e->reason) {
            Auth0ManagementException::NOT_CONFIGURED => __('A ligação ao Auth0 não está configurada: falta a aplicação Machine-to-Machine (AUTH0_MANAGEMENT_CLIENT_ID e AUTH0_MANAGEMENT_CLIENT_SECRET no .env).'),
            Auth0ManagementException::NOT_AUTHORIZED => __('O Auth0 recusou o acesso: autoriza a aplicação Machine-to-Machine na Auth0 Management API (Applications › APIs › Auth0 Management API › Machine To Machine Applications) com as permissões read:users, update:users, delete:users, read:roles, read:role_members, create:role_members e delete:role_members.'),
            Auth0ManagementException::ROLE_MISSING => __('O role ":role" não existe no Auth0. Cria-o em User Management › Roles (nome em minúsculas).', ['role' => $e->role]),
            default => null,
        };

        return $message === null ? self::identityProviderUnavailable() : new self($message, 503);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->status);
    }
}
