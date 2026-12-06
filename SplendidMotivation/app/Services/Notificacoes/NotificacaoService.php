<?php

namespace App\Services\Notificacoes;

use App\Contracts\SmsSender;
use App\Jobs\Eventos\PublicarEvento;
use App\Mail\Notificacoes\AlertaMail;
use App\Models\Notification;
use App\Models\User;
use App\Services\Utilizadores\ProfileService;
use App\Support\Eventos\DomainEvent;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Notificações in-app (auth_notificacoesopenapi_1.yaml: /notificacoes) e o email/SMS que as acompanham.
 * Lê e escreve só `notifications`; o contacto e as preferências vêm da Utilizadores API (ProfileService).
 * As notificações são criadas pelo "Alertar Utilizador" (Listeners/Notificacoes/AlertarUtilizador), que
 * consome os eventos do RabbitMQ (reservas, pagamentos, entregas e lembretes `schedule.*`).
 *
 * Todas ficam na página de notificações, mesmo as que também foram por email ou SMS.
 * Email: Mailpit em local, Amazon SES em produção (MAIL_MAILER=ses). Respeita as preferências do
 * perfil (`notify_reservations`, `notify_reminders`, `notify_promotions`); o Staff recebe sempre os
 * avisos de entregas e recolhas. SMS: SmsSender (Amazon SNS), só com os lembretes ativos.
 */
class NotificacaoService
{
    /** Tipos do contrato. O cliente recebe os 4 primeiros; o Staff também `delivery` e `pickup`. */
    public const TYPES = ['reservation', 'reminder', 'deposit', 'catalog', 'delivery', 'pickup'];

    /** Preferência do perfil que decide o email de cada tipo (null = envia sempre). */
    private const EMAIL_PREFERENCE = [
        'reservation' => 'notify_reservations',
        'deposit' => 'notify_reservations',
        'reminder' => 'notify_reminders',
        'catalog' => 'notify_promotions',
        'delivery' => null,
        'pickup' => null,
    ];

    public function __construct(
        private readonly ProfileService $profiles,
        private readonly SmsSender $sms,
    ) {}

    /**
     * Cria a notificação in-app e envia, depois do commit:
     * - o email: o `$mail` dado (ex.: comprovativo de pagamento, sai sempre) ou o AlertaMail genérico,
     *   conforme as preferências do perfil; com `$email = false` não envia nenhum;
     * - o SMS `$sms`, se o utilizador tiver telemóvel e os lembretes ativos (`notify_reminders`).
     */
    public function notify(
        int $userId,
        string $type,
        string $title,
        string $message,
        ?int $reservationId = null,
        ?Mailable $mail = null,
        ?string $sms = null,
        bool $email = true,
    ): Notification {
        $notification = Notification::query()->create([
            'users_id' => $userId,
            'reservations_id' => $reservationId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'is_read' => false,
        ]);

        // No consumidor de eventos corre numa transação: só envia se a notificação ficar gravada.
        DB::afterCommit(function () use ($notification, $mail, $sms, $email) {
            // Notificações API → `notification.created` (a Web EAPI envia-a ao browser pelo WebSocket).
            PublicarEvento::dispatch(DomainEvent::make('notification.created', [
                'notification_id' => $notification->id,
                'user_id' => (int) $notification->users_id,
                'type' => $notification->type,
                'reservation_id' => $notification->reservations_id,
            ])->toArray());

            if ($email) {
                $this->sendEmail($notification, $mail);
            }
            if ($sms !== null) {
                $this->sendSms($notification, $sms);
            }
        });

        return $notification;
    }

    /**
     * Uma falha no envio (SES em baixo, endereço recusado) fica no log e não desfaz a notificação:
     * repetir o consumidor criaria notificações em duplicado.
     */
    private function sendEmail(Notification $notification, ?Mailable $mail): void
    {
        $contact = $this->profiles->contactFor((int) $notification->users_id);
        if ($contact === null) {
            return;
        }

        if ($mail === null) {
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

            $mail = new AlertaMail(
                name: $contact['name'],
                heading: (string) $notification->title,
                body: (string) $notification->message,
                actionLabel: $label,
                actionUrl: url($path),
            );
        }

        try {
            Mail::to($contact['email'], $contact['name'])->send($mail);
        } catch (Throwable $e) {
            Log::warning('Não foi possível enviar o email da notificação.', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** SMS só para quem tem telemóvel e os lembretes ativos no perfil. Falhas ficam no log. */
    private function sendSms(Notification $notification, string $text): void
    {
        $contact = $this->profiles->contactFor((int) $notification->users_id);
        if ($contact === null || blank($contact['phone']) || ! $contact['notify_reminders']) {
            return;
        }

        try {
            $this->sms->send((string) $contact['phone'], self::smsText($text));
        } catch (Throwable $e) {
            Log::warning('Não foi possível enviar o SMS da notificação.', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** Texto do SMS sem acentos (GSM-7: até 160 caracteres numa só mensagem; com acentos seriam 70). */
    public static function smsText(string $text): string
    {
        return Str::limit(Str::ascii($text), 160, '');
    }

    /**
     * Notificações do utilizador, mais recentes primeiro (todas: o histórico não se apaga).
     *
     * @param  array{type?: string, is_read?: bool}  $filters
     * @return Collection<int, Notification>
     */
    public function listFor(User $user, array $filters = []): Collection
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

        return $query->get();
    }

    public function unreadCount(User $user): int
    {
        return $this->unreadCountFor((int) $user->id);
    }

    public function unreadCountFor(int $userId): int
    {
        return Notification::query()->where('users_id', $userId)->where('is_read', false)->count();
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
