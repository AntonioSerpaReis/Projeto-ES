<?php

namespace App\Support\Notificacoes;

use App\Models\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Formato das notificações nas páginas Inertia (ecrãs 10 e 31): o mesmo que o NotificationsPanel e a
 * página do Staff já usavam (`body`, `when`, `read`), com a hora em texto no fuso de apresentação.
 */
class NotificationPresenter
{
    /**
     * @param  Collection<int, Notification>  $notifications
     * @param  array<int, array{label: string, href: string}>  $links  ex.: "Ver acerto" nos avisos da caução
     * @return array<int, array<string, mixed>>
     */
    public static function forClient(Collection $notifications, array $links = []): array
    {
        return $notifications->map(fn (Notification $n) => self::base($n) + ['action' => $links[$n->id] ?? null])->values()->all();
    }

    /**
     * Staff e Admin: separadores Reservas / Entregas e recolhas / Devoluções e cauções e botão para a encomenda.
     *
     * @param  Collection<int, Notification>  $notifications
     * @param  array<int, array{label: string, href: string}>  $links  botão de cada notificação (NotificationLinkService)
     * @return array<int, array<string, mixed>>
     */
    public static function forStaff(Collection $notifications, array $links = []): array
    {
        return $notifications->map(function (Notification $n) use ($links) {
            return self::base($n) + [
                // Separador de cada notificação; as do catálogo (manutenção concluída) só aparecem em "Todas".
                'category' => match ($n->type) {
                    'reservation' => 'reservas',
                    'delivery', 'pickup' => 'entregas',
                    'deposit', 'reminder' => 'devolucoes',
                    default => null,
                },
                // Abre a encomenda; carregar nele marca a notificação como lida.
                'action' => $links[$n->id] ?? null,
            ];
        })->values()->all();
    }

    /** "Agora", "Há 5 min", "Há 2 h", "Ontem" ou "02 nov" (no fuso `app.display_timezone`). */
    public static function when(?Carbon $at, ?Carbon $now = null): string
    {
        if ($at === null) {
            return '';
        }

        $tz = (string) config('app.display_timezone');
        $now = ($now ?? now())->copy()->setTimezone($tz);
        $at = $at->copy()->setTimezone($tz);
        $minutes = (int) floor($at->diffInMinutes($now, true));

        if ($minutes < 1) {
            return 'Agora';
        }
        if ($minutes < 60) {
            return "Há {$minutes} min";
        }
        if ($at->isSameDay($now)) {
            return 'Há '.intdiv($minutes, 60).' h';
        }
        if ($at->isSameDay($now->copy()->subDay())) {
            return 'Ontem';
        }

        return $at->locale('pt_PT')->translatedFormat('d M');
    }

    /** @return array<string, mixed> */
    private static function base(Notification $n): array
    {
        return [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'body' => $n->message,
            'when' => self::when($n->created_at),
            'read' => (bool) $n->is_read,
            'reservation_id' => $n->reservations_id,
        ];
    }
}
