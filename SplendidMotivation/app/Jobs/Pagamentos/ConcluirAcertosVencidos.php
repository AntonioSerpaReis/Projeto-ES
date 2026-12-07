<?php

namespace App\Jobs\Pagamentos;

use App\Services\Pagamentos\AcertoCaucaoService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Acertos da caução cujo prazo para contestar terminou sem contestação: captura da caução (no máximo o
 * valor cativado) e libertação/reembolso do resto. Agendado a cada 10 minutos em routes/console.php.
 */
class ConcluirAcertosVencidos implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 540;

    public function handle(AcertoCaucaoService $acertos): void
    {
        $settled = $acertos->settleDue();

        if ($settled > 0) {
            Log::info('Acertos da caução concluídos no fim do prazo.', ['acertos' => $settled]);
        }
    }
}
