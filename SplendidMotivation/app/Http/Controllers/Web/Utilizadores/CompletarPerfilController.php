<?php

namespace App\Http\Controllers\Web\Utilizadores;

use App\Http\Controllers\Controller;
use App\Http\Requests\Utilizadores\CompletarPerfilRequest;
use App\Services\Utilizadores\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $this->profiles->complete($request->user(), $request->validated());

        return redirect()->intended(route('home'));
    }
}
