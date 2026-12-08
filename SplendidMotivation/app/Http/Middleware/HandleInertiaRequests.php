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
            // WebSocket (Reverb) para o Echo no React, só com sessão iniciada. A chave é pública (como a
            // do Pusher); o segredo fica no servidor. Vem do servidor para a mesma imagem servir em
            // local e em produção sem recompilar o JavaScript.
            'realtime' => fn () => $request->user() && config('broadcasting.default') === 'reverb'
                ? [
                    'key' => (string) config('broadcasting.connections.reverb.key'),
                    'host' => config('services.reverb_public.host') ?: $request->getHost(),
                    'port' => (int) (config('services.reverb_public.port') ?: ($request->isSecure() ? 443 : 80)),
                    'scheme' => config('services.reverb_public.scheme') ?: $request->getScheme(),
                ]
                : null,
            // Mensagens de uma só vez (redirect()->with('success' | 'error', ...)).
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            // Link externo do Kibana só visível para Admin no menu GESTÃO.
            'kibana_dashboard_url' => fn () => $request->user()?->role === 'admin'
                ? config('services.kibana.dashboard_url', env('KIBANA_DASHBOARD_URL', 'http://localhost:5601/app/dashboards#/view/splendid-logs-overview?embed=true'))
                : null,
        ];
    }
}
