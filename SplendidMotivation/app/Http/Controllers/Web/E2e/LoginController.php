<?php

namespace App\Http\Controllers\Web\E2e;

use App\Http\Controllers\Controller;
use App\Models\User;
use Auth0\Laravel\Entities\CredentialEntity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Login dos testes E2E (só com E2E_MODE=true em local/testing, ver config/e2e.php): inicia a sessão do
 * Auth0 com um dos utilizadores do E2eSeeder, sem passar pelo Universal Login.
 */
class LoginController extends Controller
{
    public const EMAILS = [
        'cliente' => 'e2e-cliente@splendid.test',
        'staff' => 'e2e-staff@splendid.test',
        'admin' => 'e2e-admin@splendid.test',
    ];

    public function __invoke(Request $request, string $role): RedirectResponse
    {
        $user = User::query()->where('email', self::EMAILS[$role])->firstOrFail();

        Auth::guard('web')->login(CredentialEntity::create(user: $user, accessTokenExpiration: now()->addDay()->getTimestamp()));
        Auth::setUser($user);

        $next = (string) $request->query('next', '/');

        return redirect(str_starts_with($next, '/') && ! str_starts_with($next, '//') ? $next : '/');
    }
}
