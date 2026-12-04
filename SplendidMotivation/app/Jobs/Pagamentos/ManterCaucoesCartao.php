<?php

namespace App\Jobs\Pagamentos;

use App\Services\Pagamentos\CaucaoService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Cauções no cartão: cativa as adiadas que chegaram ao dia e renova as que estão perto de expirar.
 * Agendado de hora a hora em routes/console.php.
 */
class ManterCaucoesCartao implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3000;

    public function handle(CaucaoService $caucoes): void
    {
        $authorized = $caucoes->authorizeDue();
        $renewed = $caucoes->renewExpiring();

        if ($authorized + $renewed > 0) {
            Log::info('Cauções no cartão atualizadas.', ['cativadas' => $authorized, 'renovadas' => $renewed]);
        }
    }
}
