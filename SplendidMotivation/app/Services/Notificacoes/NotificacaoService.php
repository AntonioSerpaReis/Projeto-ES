<?php

namespace App\Services\Notificacoes;

use App\Mail\Notificacoes\AlertaMail;
use App\Models\Notification;
use App\Models\User;
use App\Services\Utilizadores\ProfileService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notificações in-app (auth_notificacoesopenapi_1.yaml: /notificacoes) e o email que as acompanha.
 * Lê e escreve só `notifications`; o contacto e as preferências vêm da Utilizadores API (ProfileService).
 * As notificações são criadas pelo "Alertar Utilizador" (Listeners/Notificacoes/AlertarUtilizador)
 * quando acontece algo numa reserva, num pagamento ou numa entrega.
 *
 * Email: Mailpit em local, Amazon SES em produção (MAIL_MAILER=ses). Respeita as preferências do
 * perfil (`notify_reservations`, `notify_reminders`, `notify_promotions`); o Staff recebe sempre os
 * avisos de entregas e recolhas.
 */
class NotificacaoService
{
    /** Tipos do contrato. O cliente recebe os 4 primeiros; o Staff também `delivery` e `pickup`. */
    public const TYPES = ['reservation', 'reminder', 'deposit', 'catalog', 'delivery', 'pickup'];

    /** Máximo de notificações mostradas nas páginas (as mais recentes). */
    public const PAGE_LIMIT = 50;

    /** Preferência do perfil que decide o email de cada tipo (null = envia sempre). */
    private const EMAIL_PREFERENCE = [
        'reservation' => 'notify_reservations',
        'deposit' => 'notify_reservations',
        'reminder' => 'notify_reminders',
        'catalog' => 'notify_promotions',
        'delivery' => null,
        'pickup' => null,
    ];

    public function __construct(private readonly ProfileService $profiles) {}

    /** Cria a notificação in-app e envia o email correspondente (se o utilizador o quiser receber). */
    public function notify(int $userId, string $type, string $title, string $message, ?int $reservationId = null): Notification
    {
        $notification = Notification::query()->create([
            'users_id' => $userId,
            'reservations_id' => $reservationId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'is_read' => false,
        ]);

        $this->sendEmail($notification);

        return $notification;
    }

    /**
     * Uma falha no envio (SES em baixo, endereço recusado) fica no log e não desfaz a notificação:
     * repetir o listener criaria notificações em duplicado.
     */
    private function sendEmail(Notification $notification): void
    {
        $contact = $this->profiles->contactFor((int) $notification->users_id);
        if ($contact === null) {
            return;
        }

        $preference = self::EMAIL_PREFERENCE[$notification->type] ?? null;
        if ($preference !== null && ! $contact[$preference]) {
            return;
        }

        [$label, $path] = match (true) {
            $notification->type === 'pickup' => ['Ver recolhas', '/ops/recolhas'],
            $notification->type === 'delivery' => ['Ver entregas', '/ops/entregas'],
            $notification->reservations_id !== null && $contact['role'] === 'user' => ['Ver as minhas reservas', '/reservas'],
            $contact['role'] === 'user' => ['Ver notificações', '/notificacoes'],
            default => ['Ver notificações', '/ops/notificacoes'],
        };

        try {
            Mail::to($contact['email'], $contact['name'])->send(new AlertaMail(
                name: $contact['name'],
                heading: (string) $notification->title,
                body: (string) $notification->message,
                actionLabel: $label,
                actionUrl: url($path),
            ));
        } catch (Throwable $e) {
            Log::warning('Não foi possível enviar o email da notificação.', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
            ]);
        }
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
