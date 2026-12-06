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
     * @return array<int, array<string, mixed>>
     */
    public static function forClient(Collection $notifications): array
    {
        return $notifications->map(fn (Notification $n) => self::base($n))->values()->all();
    }

    /**
     * Staff e Admin: separadores Entregas / Recolhas e botão para o painel.
     *
     * @param  Collection<int, Notification>  $notifications
     * @return array<int, array<string, mixed>>
     */
    public static function forStaff(Collection $notifications): array
    {
        return $notifications->map(function (Notification $n) {
            $isCollection = $n->type === 'pickup';

            return self::base($n) + [
                // Novas reservas e devoluções a vencer só aparecem em "Todas" e "Não lidas".
                'category' => match ($n->type) {
                    'delivery' => 'entregas',
                    'pickup' => 'recolhas',
                    default => null,
                },
                'action' => in_array($n->type, ['delivery', 'pickup'], true)
                    ? ['label' => $isCollection ? 'Ver recolhas' : 'Ver entregas', 'href' => $isCollection ? '/ops/recolhas' : '/ops/entregas']
                    : null,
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
