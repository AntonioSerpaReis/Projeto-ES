<?php

namespace App\Services\Utilizadores;

use App\Contracts\Auth0Management;
use App\Exceptions\Auth0ManagementException;
use App\Exceptions\Utilizadores\UserAdminException;
use App\Models\User;
use App\Services\Reservas\ReservationQueryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Gestão de utilizadores pelo Admin (GET/PUT/DELETE /utilizadores). O papel e o bloqueio
 * também são aplicados no Auth0, senão o login seguinte repunha o estado antigo.
 */
class UserAdminService
{
    public const PER_PAGE = 15;

    public function __construct(
        private readonly Auth0Management $auth0,
        private readonly ReservationQueryService $reservations,
    ) {}

    /**
     * @param  array{role?: string, search?: string, include_deleted?: bool}  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return User::query()
            ->when($filters['include_deleted'] ?? false, fn ($q) => $q->withTrashed())
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when($filters['search'] ?? null, function ($q, $search) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('nif', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Contagens para os separadores da página Gestão de utilizadores (inclui contas desativadas).
     *
     * @return array{all: int, user: int, staff: int, admin: int}
     */
    public function roleCounts(): array
    {
        $byRole = User::withTrashed()->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');

        return [
            'all' => (int) $byRole->sum(),
            'user' => (int) ($byRole['user'] ?? 0),
            'staff' => (int) ($byRole['staff'] ?? 0),
            'admin' => (int) ($byRole['admin'] ?? 0),
        ];
    }

    /**
     * @param  array{name?: string, phone?: ?string, role?: string, restore?: bool}  $data
     */
    public function update(User $admin, User $user, array $data): User
    {
        if (isset($data['role']) && $data['role'] !== $user->role) {
            if ($user->is($admin)) {
                throw UserAdminException::conflict(__('Não podes alterar o teu próprio papel.'));
            }

            $this->callAuth0(fn () => $this->auth0->setRole($user, $data['role']));
            $user->role = $data['role'];
        }

        if (($data['restore'] ?? false) && $user->trashed()) {
            $this->callAuth0(fn () => $this->auth0->setBlocked($user, false));
            $user->restore();
        }

        $user->fill(collect($data)->only(['name', 'phone'])->all());
        $user->save();

        return $user;
    }

    public function deactivate(User $admin, User $user): void
    {
        if ($user->is($admin)) {
            throw UserAdminException::conflict(__('Não podes desativar a tua própria conta.'));
        }

        if ($this->reservations->hasActiveReservations($user)) {
            throw UserAdminException::conflict(__('O utilizador tem reservas ativas.'));
        }

        $user->delete();

        // Uma conta desativada já não entra (UserSyncService); o bloqueio no Auth0 é uma camada extra.
        try {
            $this->auth0->setBlocked($user, true);
        } catch (Auth0ManagementException $e) {
            report($e);
        }
    }

    private function callAuth0(callable $operation): void
    {
        try {
            $operation();
        } catch (Auth0ManagementException $e) {
            report($e);

            throw UserAdminException::identityProviderUnavailable();
        }
    }
}
