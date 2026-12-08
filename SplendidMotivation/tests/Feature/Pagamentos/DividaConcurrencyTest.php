<?php

namespace Tests\Feature\Pagamentos;

use App\Models\DepositSettlement;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Pagamento da dívida do acerto com pedidos realmente em paralelo (duplo clique, dois separadores):
 * vários processos PHP pagam a mesma dívida ao mesmo tempo, cada um com a sua ligação ao MySQL.
 * Só um pode cobrar; os outros recebem "não há nada em dívida" ou "pagamento em curso".
 *
 * Usa DatabaseTruncation (e não RefreshDatabase): os outros processos só veem dados já gravados.
 * As tabelas são limpas no fim para não sobrarem dados para os testes seguintes.
 */
class DividaConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    private const WORKERS = 6;

    /** Deixa as tabelas vazias para os testes seguintes (que usam RefreshDatabase e não as limpam). */
    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    public function test_parallel_payments_of_the_same_debt_charge_it_only_once(): void
    {
        $client = User::factory()->create(['phone' => '+351912345678']);
        $reservation = Reservation::factory()->create(['user_id' => $client->id, 'status' => 'completed']);
        $settlement = DepositSettlement::query()->create([
            'reservations_id' => $reservation->id, 'user_id' => $client->id, 'status' => DepositSettlement::SETTLED,
            'payment_method' => 'mbway', 'deposit' => 100, 'proposed_late_fee' => 0, 'proposed_damage_fee' => 150,
            'late_fee' => 0, 'damage_fee' => 150, 'charged' => 100, 'returned' => 0, 'outstanding' => 50, 'settled_at' => now(),
        ]);

        $startAt = microtime(true) + 2.0; // tempo para todos os processos arrancarem o Laravel
        $results = Process::pool(function (Pool $pool) use ($settlement, $startAt) {
            foreach (range(1, self::WORKERS) as $i) {
                $pool->path(base_path())->env($this->childEnv())->timeout(60)
                    ->command([...$this->php(), 'tests/Concurrency/divida-worker.php', (string) $settlement->id, sprintf('%.6F', $startAt)]);
            }
        })->start()->wait();

        $outputs = collect($results->collect())->map(function ($result) {
            $this->assertTrue($result->successful(), $result->errorOutput());

            return trim($result->output());
        });

        $this->assertCount(1, $outputs->filter(fn (string $o) => str_starts_with($o, 'ok ')), $outputs->implode(' | '));
        $this->assertCount(self::WORKERS - 1, $outputs->filter(fn (string $o) => $o === 'conflict'), $outputs->implode(' | '));

        $payments = Payment::query()->where('reservations_id', $reservation->id)->where('type', 'damage')->get();
        $this->assertCount(1, $payments);
        $this->assertSame('completed', $payments->first()->status);
        $this->assertEquals(50, (float) $payments->first()->amount);
        $this->assertNotNull($settlement->fresh()->outstanding_paid_at);
    }

    /** O mesmo PHP (e php.ini) que corre os testes. @return array<int, string> */
    private function php(): array
    {
        $ini = php_ini_loaded_file();

        return $ini && php_ini_scanned_files() === false ? [PHP_BINARY, '-n', '-c', $ini] : [PHP_BINARY];
    }

    /** Base de dados de testes (phpunit.xml) para os processos filhos, sem broker nem email. @return array<string, string> */
    private function childEnv(): array
    {
        $db = config('database.connections.'.config('database.default'));

        return [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => (string) config('database.default'),
            'DB_HOST' => (string) $db['host'],
            'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => (string) $db['database'],
            'DB_USERNAME' => (string) $db['username'],
            'DB_PASSWORD' => (string) $db['password'],
            'DB_URL' => '',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'EVENT_BUS' => 'sync',
            'BROADCAST_CONNECTION' => 'log',
            'MAIL_MAILER' => 'array',
        ];
    }
}
