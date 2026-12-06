<?php

namespace App\Jobs\Logistica;

use App\Services\Logistica\LembretesEntregasService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Scheduler (todos os dias às 18h, fuso dos Açores): avisa cada colaborador das entregas e
 * recolhas de amanhã (`schedule.deliveries_tomorrow`).
 */
class PublicarVesperaEntregas implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function handle(LembretesEntregasService $lembretes): void
    {
        $published = $lembretes->publishTomorrow();

        if ($published > 0) {
            Log::info('Avisos da véspera das entregas publicados.', ['staff' => $published]);
        }
    }
}
