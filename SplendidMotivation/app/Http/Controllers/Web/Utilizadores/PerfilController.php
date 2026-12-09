<?php

namespace App\Http\Controllers\Web\Utilizadores;

use App\Contracts\Auth0Management;
use App\Exceptions\Utilizadores\Auth0ManagementException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Utilizadores\UpdateAvatarRequest;
use App\Http\Requests\Utilizadores\UpdatePerfilRequest;
use App\Http\Resources\Utilizadores\UserResource;
use App\Services\Utilizadores\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Página /perfil (ecrã 8 · Perfil). Usa o mesmo Form Request e Service da API PUT /perfil.
 */
class PerfilController extends Controller
{
    public function __construct(private readonly ProfileService $profiles) {}

    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Cliente/Perfil', [
            'profile' => (new UserResource($user))->resolve($request),
            'security' => [
                'login_provider' => $this->profiles->loginProvider($user),
                'can_change_password' => $this->profiles->canChangePassword($user),
            ],
        ]);
    }

    /**
     * "Eliminar conta": desativa (soft delete) e termina a sessão também no Auth0.
     */
    public function destroy(Request $request): SymfonyResponse
    {
        $user = $request->user();

        if ($blocker = $this->profiles->deactivationBlocker($user)) {
            return back()->with('error', $blocker);
        }

        $this->profiles->deactivate($user);

        // Navegação completa (não XHR): o /logout redireciona para o Auth0, noutro domínio.
        return Inertia::location(route('logout'));
    }

    /**
     * "Alterar password": o Auth0 envia o email com o link de redefinição.
     */
    public function sendPasswordChange(Request $request, Auth0Management $auth0): RedirectResponse
    {
        $user = $request->user();

        if (! $this->profiles->canChangePassword($user)) {
            return back()->with('error', __('A tua conta entra com um fornecedor externo: a password é gerida por ele.'));
        }

        try {
            $auth0->sendPasswordChangeEmail($user);
        } catch (Auth0ManagementException $e) {
            report($e);

            return back()->with('error', __('Não foi possível enviar o email agora. Tenta novamente mais tarde.'));
        }

        return back()->with('success', __('Enviámos um email para :email com o link para alterares a password.', [
            'email' => $user->email,
        ]));
    }

    public function update(UpdatePerfilRequest $request): RedirectResponse
    {
        // Utilizador atualizado na sessão: a cache do SDK do Auth0 mostraria os dados antigos uns segundos.
        Auth::setUser($this->profiles->update($request->user(), $request->validated()));

        return back()->with('success', __('Perfil atualizado com sucesso.'));
    }

    public function updateAvatar(UpdateAvatarRequest $request): RedirectResponse
    {
        Auth::setUser($this->profiles->updateAvatar($request->user(), $request->file('avatar')));

        return back()->with('success', __('Fotografia de perfil atualizada.'));
    }
}
