<?php

namespace App\Http\Controllers\Web\Utilizadores;

use App\Http\Controllers\Controller;
use App\Http\Requests\Utilizadores\CompletarPerfilRequest;
use App\Services\Utilizadores\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class CompletarPerfilController extends Controller
{
    public function __construct(private readonly ProfileService $profiles) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasCompletedProfile()) {
            return redirect()->intended(route('home'));
        }

        return Inertia::render('Cliente/CompletarPerfil', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'nif' => $user->nif,
                'phone' => $user->phone,
            ],
        ]);
    }

    public function store(CompletarPerfilRequest $request): RedirectResponse
    {
        $user = $this->profiles->complete($request->user(), $request->validated());

        // O SDK do Auth0 guarda o utilizador da sessão em cache uns segundos: sem isto, o pedido
        // seguinte ainda o via sem NIF e voltava a mandá-lo para /completar-perfil.
        Auth::setUser($user);

        return redirect()->intended(route('home'));
    }
}
