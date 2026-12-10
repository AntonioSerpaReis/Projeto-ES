<?php

namespace App\Services\Utilizadores;

use App\Models\User;
use App\Services\Reservas\ReservationQueryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Dados de perfil guardados localmente (o Auth0 guarda só a identidade).
 */
class ProfileService
{
    public function __construct(private readonly ReservationQueryService $reservations) {}

    /**
     * Contacto e preferências de aviso de um utilizador (para a Notificações API enviar emails).
     * Null se o utilizador não existir, estiver desativado ou não tiver email.
     *
     * @return array{name: string, email: string, phone: string|null, role: string, notify_reservations: bool, notify_reminders: bool, notify_promotions: bool}|null
     */
    public function contactFor(int $userId): ?array
    {
        $user = User::query()->find($userId);

        if ($user === null || $user->anonymized_at !== null || blank($user->email)) {
            return null;
        }

        return [
            'name' => (string) $user->name,
            'email' => (string) $user->email,
            'phone' => blank($user->phone) ? null : (string) $user->phone,
            'role' => (string) $user->role,
            'notify_reservations' => (bool) ($user->notify_reservations ?? true),
            'notify_reminders' => (bool) ($user->notify_reminders ?? true),
            'notify_promotions' => (bool) ($user->notify_promotions ?? false),
        ];
    }

    /**
     * Nomes a mostrar (ex.: cliente e colaboradores na página da reserva do Staff).
     *
     * @param  array<int, int>  $ids
     * @return array<int, string> [id => nome]
     */
    public function namesFor(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }

        return User::withTrashed()
            ->whereIn('id', $ids)
            ->get(['id', 'name', 'billing_name', 'anonymized_at'])
            ->mapWithKeys(fn (User $u) => [(int) $u->id => $u->anonymized_at !== null ? __('Utilizador removido') : (string) $u->name])
            ->all();
    }

    /** NIF da conta (para confirmar a identidade no levantamento), ou null se não tiver. */
    public function nifFor(int $userId): ?string
    {
        $nif = User::query()->whereKey($userId)->value('nif');

        return blank($nif) ? null : (string) $nif;
    }

    /**
     * Equipa ativa (Staff e Admin, ou só os papéis pedidos), para os avisos de novas reservas e devoluções a vencer.
     *
     * @param  array<int, string>  $roles
     * @return array<int, int> ids
     */
    public function teamMemberIds(array $roles = ['staff', 'admin']): array
    {
        return User::query()
            ->whereIn('role', $roles)
            ->whereNull('anonymized_at')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Colaboradores do Staff ativos, por nome (para o Admin escolher de quem vê as entregas e recolhas).
     *
     * @return list<array{id: int, name: string}>
     */
    public function staffMembers(): array
    {
        return User::query()
            ->where('role', 'staff')
            ->whereNull('anonymized_at')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => (int) $u->id, 'name' => (string) $u->name])
            ->values()
            ->all();
    }

    /**
     * Completa o perfil depois do primeiro login: NIF, telemóvel e aceitação dos termos.
     *
     * @param  array{nif: string, phone: string}  $data
     */
    public function complete(User $user, array $data): User
    {
        $user->fill([
            'nif' => $data['nif'],
            'phone' => $data['phone'],
        ]);
        $user->terms_accepted_at ??= now();
        $user->save();

        return $user;
    }

    /**
     * Atualiza os dados pessoais, de faturação e as preferências (só os campos recebidos).
     * O email e o papel não passam por aqui (Auth0 / administrador).
     *
     * @param  array<string, mixed>  $data  dados já validados (UpdatePerfilRequest)
     */
    public function update(User $user, array $data): User
    {
        $user->fill(collect($data)->only([
            'name', 'phone', 'avatar_url',
            'nif', 'billing_name', 'address', 'postal_code', 'city', 'country',
            'notify_reservations', 'notify_reminders', 'notify_promotions',
        ])->all());

        $user->save();

        return $user;
    }

    /**
     * Motivo pelo qual o próprio utilizador não pode eliminar a conta, ou null se pode.
     */
    public function deactivationBlocker(User $user): ?string
    {
        if ($user->role === 'admin') {
            return __('Uma conta de administrador só pode ser desativada por outro administrador.');
        }

        if ($this->reservations->hasActiveReservations($user)) {
            return __('Tens reservas ativas. Cancela-as ou espera que terminem antes de eliminar a conta.');
        }

        return null;
    }

    /**
     * Desativa a conta (soft delete): os dados ficam para as faturas e o histórico, mas o login deixa de entrar.
     */
    public function deactivate(User $user): void
    {
        $user->delete();
    }

    /**
     * Fornecedor do login a partir do auth0_id ("auth0|..." = email e password; "google-oauth2|..." = Google).
     */
    public function loginProvider(User $user): string
    {
        return str_contains((string) $user->auth0_id, '|')
            ? strstr((string) $user->auth0_id, '|', true)
            : 'auth0';
    }

    /**
     * Só as contas email + password do Auth0 têm password que possamos mandar redefinir.
     */
    public function canChangePassword(User $user): bool
    {
        return $this->loginProvider($user) === 'auth0';
    }

    /**
     * Guarda a nova fotografia de perfil (substitui a anterior) e atualiza o avatar_url.
     */
    public function updateAvatar(User $user, UploadedFile $file): User
    {
        $media = $user->addMedia($file)
            ->usingFileName(Str::uuid().'.'.$file->extension())
            ->toMediaCollection(User::AVATAR_COLLECTION);

        $user->avatar_url = $media->getUrl();
        $user->save();

        return $user;
    }
}
