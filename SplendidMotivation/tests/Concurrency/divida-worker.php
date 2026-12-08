<?php

/**
 * Processo à parte para o teste de concorrência do pagamento da dívida do acerto
 * (tests/Feature/Pagamentos/DividaConcurrencyTest).
 * Uso: php divida-worker.php <settlement_id> <instante unix (float) em que todos arrancam>
 * Escreve "ok <payment_id>" ou "conflict". Usa o gateway falso dos E2E (MB WAY aprovado logo, sem rede).
 */

use App\Contracts\PaymentGateway;
use App\Exceptions\Pagamentos\SettlementNotAllowedException;
use App\Integrations\E2e\E2ePaymentGateway;
use App\Models\DepositSettlement;
use App\Models\User;
use App\Services\Pagamentos\DividaService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$app->bind(PaymentGateway::class, E2ePaymentGateway::class);

[$script, $settlementId, $startAt] = $argv;
$settlement = DepositSettlement::query()->findOrFail((int) $settlementId);
$user = User::query()->findOrFail($settlement->user_id);

// Todos os processos chegam aqui antes do instante combinado: arrancam ao mesmo tempo.
usleep((int) max(0, ((float) $startAt - microtime(true)) * 1_000_000));

try {
    $result = $app->make(DividaService::class)->pay($user, $settlement, ['payment_method' => 'mbway', 'mbway_phone' => $user->phone]);
    echo 'ok '.$result['payment']->id;
} catch (SettlementNotAllowedException) {
    echo 'conflict';
}
