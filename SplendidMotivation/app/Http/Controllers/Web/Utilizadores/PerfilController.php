<?php

namespace App\Http\Controllers\Web\Utilizadores;

use App\Http\Controllers\Controller;
use App\Http\Requests\Utilizadores\UpdateAvatarRequest;
use App\Http\Requests\Utilizadores\UpdatePerfilRequest;
use App\Http\Resources\Utilizadores\UserResource;
use App\Services\Utilizadores\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página /perfil (ecrã 8 · Perfil). Usa o mesmo Form Request e Service da API PUT /perfil.
 */
class PerfilController extends Controller
{
    public function __construct(private readonly ProfileService $profiles) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('Cliente/Perfil', [
            'profile' => (new UserResource($request->user()))->resolve($request),
        ]);
    }

    public function update(UpdatePerfilRequest $request): RedirectResponse
    {
        $this->profiles->update($request->user(), $request->validated());

        return back()->with('success', __('Perfil atualizado com sucesso.'));
    }

    public function updateAvatar(UpdateAvatarRequest $request): RedirectResponse
    {
        $this->profiles->updateAvatar($request->user(), $request->file('avatar'));

        return back()->with('success', __('Fotografia de perfil atualizada.'));
    }
}
