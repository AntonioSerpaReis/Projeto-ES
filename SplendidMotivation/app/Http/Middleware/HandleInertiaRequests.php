<?php

namespace App\Http\Middleware;

use App\Services\Notificacoes\NotificacaoService;
use App\Services\Reservas\CarrinhoService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                // Só o necessário para a navbar e para o RBAC no React (sem NIF, morada, telefone).
                'user' => $request->user()?->only(['id', 'name', 'email', 'role', 'avatar_url']),
            ],
            // Linhas no carrinho (badge da navbar); só os clientes têm carrinho.
            'cart_count' => fn () => $request->user()?->role === 'user'
                ? app(CarrinhoService::class)->count($request->user())
                : 0,
            // Notificações por ler (badge do sino na navbar e na barra lateral do Staff/Admin).
            'notifications_unread' => fn () => $request->user()
                ? app(NotificacaoService::class)->unreadCount($request->user())
                : 0,
            // Mensagens de uma só vez (redirect()->with('success' | 'error', ...)).
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }
}
