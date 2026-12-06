<?php

namespace App\Jobs\Reservas;

use App\Services\Reservas\LembretesService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Scheduler (a cada 10 minutos): publica os lembretes `schedule.reservation_starting` (véspera do
 * início) e `schedule.reservation_ending` (último dia) que ainda não saíram.
 */
class PublicarLembretesReservas implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Só um job destes na fila de cada vez. */
    public int $uniqueFor = 600;

    public function handle(LembretesService $lembretes): void
    {
        $published = $lembretes->publishDue();

        if ($published['starting'] + $published['ending'] > 0) {
            Log::info('Lembretes de reservas publicados.', $published);
        }
    }
}
