<?php

namespace App\Services\Notificacoes;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Notificações in-app (auth_notificacoesopenapi_1.yaml: /notificacoes). Lê e escreve só `notifications`.
 * As notificações são criadas pelo "Alertar Utilizador" (Listeners/Notificacoes/AlertarUtilizador)
 * quando acontece algo numa reserva, num pagamento ou numa entrega.
 */
class NotificacaoService
{
    /** Tipos do contrato. O cliente recebe os 4 primeiros; o Staff também `delivery` e `pickup`. */
    public const TYPES = ['reservation', 'reminder', 'deposit', 'catalog', 'delivery', 'pickup'];

    /** Máximo de notificações mostradas nas páginas (as mais recentes). */
    public const PAGE_LIMIT = 50;

    public function notify(int $userId, string $type, string $title, string $message, ?int $reservationId = null): Notification
    {
        return Notification::query()->create([
            'users_id' => $userId,
            'reservations_id' => $reservationId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'is_read' => false,
        ]);
    }

    /**
     * Notificações do utilizador, mais recentes primeiro.
     *
     * @param  array{type?: string, is_read?: bool}  $filters
     * @return Collection<int, Notification>
     */
    public function listFor(User $user, array $filters = [], ?int $limit = null): Collection
    {
        $query = Notification::query()
            ->where('users_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (array_key_exists('is_read', $filters)) {
            $query->where('is_read', (bool) $filters['is_read']);
        }

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    public function unreadCount(User $user): int
    {
        return Notification::query()->where('users_id', $user->id)->where('is_read', false)->count();
    }

    public function find(int $id): ?Notification
    {
        return Notification::query()->find($id);
    }

    public function markRead(Notification $notification): Notification
    {
        if (! $notification->is_read) {
            $notification->update(['is_read' => true]);
        }

        return $notification;
    }

    /** @return int notificações marcadas */
    public function markAllRead(User $user): int
    {
        return Notification::query()
            ->where('users_id', $user->id)
            ->where('is_read', false)
            ->update(['is_read' => true, 'updated_at' => now()]);
    }
}
