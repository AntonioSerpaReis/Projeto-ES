<?php

namespace App\Jobs\Reservas;

use App\Services\Reservas\ReservaService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Liberta as reservas `pending` cujo bloqueio de 15 min do checkout expirou sem pagamento.
 * Agendado a cada minuto em routes/console.php.
 */
class ExpirePendingReservations implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Só um job destes na fila de cada vez. */
    public int $uniqueFor = 300;

    public function handle(ReservaService $reservas): void
    {
        $expired = $reservas->expirePending();

        if ($expired > 0) {
            Log::info('Reservas pendentes expiradas canceladas.', ['count' => $expired]);
        }
    }
}
