<?php

/**
 * Processo à parte para o teste de concorrência do checkout (tests/Feature/Reservas/CheckoutConcurrencyTest).
 * Uso: php checkout-worker.php <user_id> <instante unix (float) em que todos arrancam>
 * Escreve "ok <reservation_id>" ou "conflict".
 */

use App\Models\User;
use App\Services\Reservas\CheckoutService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$script, $userId, $startAt] = $argv;
$user = User::query()->findOrFail((int) $userId);

// Todos os processos chegam aqui antes do instante combinado: arrancam ao mesmo tempo.
usleep((int) max(0, ((float) $startAt - microtime(true)) * 1_000_000));

try {
    $result = $app->make(CheckoutService::class)->create($user, [
        'contact_details' => ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'nif' => $user->nif],
        'delivery_method' => 'pickup',
        'pickup_datetime' => now()->addDays(10)->setTime(10, 0)->toIso8601String(),
    ]);
    echo 'ok '.$result['reservation']->id;
} catch (ValidationException) {
    echo 'conflict';
}
