<?php

namespace App\Jobs\Pagamentos;

use App\Models\Payment;
use App\Services\Pagamentos\ReembolsoService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Volta a tentar os reembolsos `pending` (gateway em baixo, credenciais em falta, Multibanco por
 * liquidar). Agendado em routes/console.php.
 */
class ProcessarReembolsosPendentes implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 900;

    public function handle(ReembolsoService $reembolsos): void
    {
        Payment::query()
            ->where('type', 'refund')
            ->where('status', 'pending')
            ->where('created_at', '<', now()->subMinutes(5))
            ->orderBy('id')
            ->pluck('id')
            ->each(fn (int $id) => (new ProcessarReembolso($id))->handle($reembolsos));
    }
}
