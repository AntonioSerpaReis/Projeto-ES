<?php

namespace App\Services\Logistica;

use App\Jobs\Eventos\PublicarEvento;
use App\Models\Delivery;
use App\Services\Reservas\ReservaService;
use App\Support\Eventos\DomainEvent;
use Carbon\CarbonInterface;

/**
 * Véspera das entregas (diagrama: Scheduler → `schedule.*`): às 18h (fuso de apresentação) publica,
 * para cada colaborador, `schedule.deliveries_tomorrow` com as entregas e recolhas que lhe estão
 * atribuídas no dia seguinte. Só contam reservas pagas ou em curso. O `id` do evento é fixo por
 * colaborador e dia, por isso o aviso nunca sai duas vezes. Sem moradas no evento (RGPD).
 */
class LembretesEntregasService
{
    private const ACTIVE_RESERVATION = ['confirmed', 'in_progress'];

    public function __construct(private readonly ReservaService $reservas) {}

    /** @return int eventos publicados (um por colaborador com paragens amanhã) */
    public function publishTomorrow(?CarbonInterface $now = null): int
    {
        $tz = (string) config('app.display_timezone');
        $day = ($now ?? now())->copy()->setTimezone($tz)->addDay()->startOfDay();

        $stops = Delivery::query()
            ->whereNotNull('staff_id')
            ->where('is_delivered', false)
            ->whereBetween('scheduled_at', [$day->copy()->utc(), $day->copy()->endOfDay()->utc()])
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get(['id', 'reservations_id', 'staff_id', 'type', 'scheduled_at']);

        $statuses = $this->reservas->statusesByIds($stops->pluck('reservations_id')->map(fn ($id) => (int) $id)->all());
        $stops = $stops->filter(fn (Delivery $d) => in_array($statuses[$d->reservations_id] ?? null, self::ACTIVE_RESERVATION, true));

        $date = $day->toDateString();

        foreach ($stops->groupBy('staff_id') as $staffId => $own) {
            PublicarEvento::dispatch(DomainEvent::make('schedule.deliveries_tomorrow', [
                'staff_id' => (int) $staffId,
                'date' => $date,
                'stops' => $own->map(fn (Delivery $d) => [
                    'delivery_id' => $d->id,
                    'reservation_id' => (int) $d->reservations_id,
                    'type' => (string) $d->type,
                    'scheduled_at' => $d->scheduled_at?->toIso8601ZuluString(),
                ])->values()->all(),
            ], DomainEvent::stableId("schedule.deliveries_tomorrow:{$staffId}:{$date}"))->toArray());
        }

        return $stops->groupBy('staff_id')->count();
    }
}
