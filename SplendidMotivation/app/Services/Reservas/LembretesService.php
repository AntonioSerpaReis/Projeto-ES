<?php

namespace App\Services\Reservas;

use App\Jobs\Eventos\PublicarEvento;
use App\Models\Reservation;
use App\Support\Eventos\DomainEvent;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Lembretes das reservas, publicados no RabbitMQ pelo scheduler (a cada 10 minutos):
 * - `schedule.reservation_starting`: véspera do primeiro dia (reservas `confirmed`);
 * - `schedule.reservation_ending`: último dia (reservas `confirmed` ou `in_progress`).
 * Saem a partir de config('reservas.reminder_hour') no fuso de apresentação. Cada lembrete fica
 * marcado na reserva e tem um `id` fixo, por isso nunca é publicado nem tratado duas vezes.
 */
class LembretesService
{
    /** @return array{starting: int, ending: int} lembretes publicados */
    public function publishDue(?CarbonInterface $now = null): array
    {
        $local = ($now ?? now())->copy()->setTimezone((string) config('app.display_timezone'));

        if ($local->hour < (int) config('reservas.reminder_hour')) {
            return ['starting' => 0, 'ending' => 0];
        }

        $today = $local->toDateString();
        $tomorrow = $local->copy()->addDay()->toDateString();

        return [
            'starting' => $this->publish('schedule.reservation_starting', 'start_reminder_sent_at', 'start_date', $tomorrow, ['confirmed']),
            'ending' => $this->publish('schedule.reservation_ending', 'end_reminder_sent_at', 'end_date', $today, ['confirmed', 'in_progress']),
        ];
    }

    /**
     * @param  array<int, string>  $statuses
     */
    private function publish(string $type, string $flag, string $dateField, string $date, array $statuses): int
    {
        // Primeiro dia = menor start_date dos itens; último dia = maior end_date.
        $aggregate = $dateField === 'start_date' ? 'MIN(start_date)' : 'MAX(end_date)';

        $ids = Reservation::query()
            ->whereIn('status', $statuses)
            ->whereNull($flag)
            ->whereIn('id', fn ($q) => $q->from('reservation_items')
                ->select('reservation_id')
                ->groupBy('reservation_id')
                ->havingRaw("{$aggregate} = ?", [$date]))
            ->orderBy('id')
            ->pluck('id');

        $published = 0;

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $type, $flag, $dateField, $date, $statuses, &$published) {
                /** @var Reservation|null $locked */
                $locked = Reservation::query()->lockForUpdate()->find($id);

                if ($locked === null || $locked->{$flag} !== null || ! in_array($locked->status, $statuses, true)) {
                    return;
                }

                $locked->forceFill([$flag => now()])->save();

                // Publica só depois do commit (a marca e o evento ficam sempre juntos).
                PublicarEvento::dispatch(DomainEvent::make($type, [
                    'reservation_id' => $locked->id,
                    'user_id' => (int) $locked->user_id,
                    $dateField => $date,
                ], DomainEvent::stableId("{$type}:{$locked->id}:{$date}"))->toArray())->afterCommit();

                $published++;
            });
        }

        return $published;
    }
}
