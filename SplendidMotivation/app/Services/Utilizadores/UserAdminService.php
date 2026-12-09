<?php

namespace App\Services\Utilizadores;

use App\Contracts\Auth0Management;
use App\Exceptions\Utilizadores\Auth0ManagementException;
use App\Exceptions\Utilizadores\UserAdminException;
use App\Models\User;
use App\Services\Equipamentos\MaintenanceQueryService;
use App\Services\Logistica\StaffActivityQueryService;
use App\Services\Notificacoes\NotificationCleanupService;
use App\Services\Reservas\ReservationQueryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Gestão de utilizadores pelo Admin (GET/PUT/DELETE /utilizadores). O papel e a remoção
 * também são aplicados no Auth0, senão o login seguinte repunha o estado antigo.
 */
class UserAdminService
{
    public const PER_PAGE = 15;

    public function __construct(
        private readonly Auth0Management $auth0,
        private readonly ReservationQueryService $reservations,
        private readonly StaffActivityQueryService $staffActivity,
        private readonly MaintenanceQueryService $maintenances,
        private readonly NotificationCleanupService $notifications,
    ) {}

    /**
     * @param  array{role?: string, search?: string, include_deleted?: bool}  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return User::query()
            ->whereNull('anonymized_at') // contas removidas com histórico não aparecem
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
     * Contagens para os separadores da página Gestão de utilizadores (inclui contas que o próprio
     * utilizador desativou no Perfil; não inclui as removidas e anonimizadas).
     *
     * @return array{all: int, user: int, staff: int, admin: int}
     */
    public function roleCounts(): array
    {
        $byRole = User::withTrashed()
            ->whereNull('anonymized_at')
            ->selectRaw('role, count(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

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

    /**
     * Remoção definitiva pelo Admin. Apaga a conta no Auth0 e depois na base de dados:
     * - sem histórico: apaga a linha (o carrinho vai em cascata; a foto e as notificações também);
     * - com histórico (reservas/faturas ou registos de staff): anonimiza os dados pessoais e mantém
     *   a linha, para as faturas e os relatórios continuarem válidos.
     *
     * @return bool true se a conta foi anonimizada em vez de apagada
     */
    public function remove(User $admin, User $user): bool
    {
        if ($user->is($admin)) {
            throw UserAdminException::conflict(__('Não podes remover a tua própria conta.'));
        }

        if ($this->reservations->hasActiveReservations($user)) {
            throw UserAdminException::conflict(__('O utilizador tem reservas ativas.'));
        }

        // Primeiro o Auth0: se falhar, nada muda na base de dados e o Admin vê o que corrigir.
        $this->callAuth0(fn () => $this->auth0->deleteUser($user));

        $hasHistory = $this->reservations->hasAnyReservation($user)
            || $this->staffActivity->hasRecords($user)
            || $this->maintenances->hasRecords($user);

        DB::transaction(function () use ($user, $hasHistory) {
            $this->notifications->deleteForUser($user);
            $user->clearMediaCollection(User::AVATAR_COLLECTION);

            if ($hasHistory) {
                $this->anonymize($user);
            } else {
                $user->forceDelete();
            }
        });

        return $hasHistory;
    }

    private function anonymize(User $user): void
    {
        $user->forceFill([
            'auth0_id' => null,
            'name' => __('Utilizador removido'),
            'email' => "removido-{$user->id}@anonimo.invalid",
            'nif' => null,
            'billing_name' => null,
            'phone' => null,
            'address' => null,
            'postal_code' => null,
            'city' => null,
            'country' => null,
            'avatar_url' => null,
            'notify_reservations' => false,
            'notify_reminders' => false,
            'notify_promotions' => false,
            'remember_token' => null,
            'anonymized_at' => now(),
        ])->save();

        if (! $user->trashed()) {
            $user->delete();
        }
    }

    private function callAuth0(callable $operation): void
    {
        try {
            $operation();
        } catch (Auth0ManagementException $e) {
            report($e);

            throw UserAdminException::fromAuth0($e);
        }
    }
}
