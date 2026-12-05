<?php

namespace Tests\Feature\Reservas;

use App\Models\CartItem;
use App\Models\Equipment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Anti double-booking com pedidos realmente em paralelo: vários processos PHP fazem o checkout da
 * última unidade ao mesmo tempo, cada um com a sua ligação ao MySQL. Só um pode ficar com ela.
 *
 * Usa DatabaseTruncation (e não RefreshDatabase): os outros processos só veem dados já gravados.
 * As tabelas são limpas no fim para não sobrarem dados para os testes seguintes.
 */
class CheckoutConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    private const CLIENTS = 8;

    /** Deixa as tabelas vazias para os testes seguintes (que usam RefreshDatabase e não as limpam). */
    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    public function test_parallel_checkouts_for_the_last_unit_book_it_only_once(): void
    {
        $equipment = Equipment::factory()->create(['daily_rate' => 100, 'security_deposit' => 50, 'stock_total' => 1]);
        $users = collect(range(1, self::CLIENTS))->map(function (int $i) use ($equipment) {
            $user = User::factory()->create(['nif' => sprintf('5%08d', $i), 'phone' => sprintf('+3519120000%02d', $i)]);
            CartItem::factory()->create([
                'user_id' => $user->id, 'equipment_id' => $equipment->id, 'quantity' => 1,
                'start_date' => now()->addDays(10)->toDateString(), 'end_date' => now()->addDays(12)->toDateString(),
            ]);

            return $user;
        });

        $startAt = microtime(true) + 2.0; // tempo para todos os processos arrancarem o Laravel
        $results = Process::pool(function (Pool $pool) use ($users, $startAt) {
            foreach ($users as $user) {
                $pool->path(base_path())->env($this->childEnv())->timeout(60)
                    ->command([...$this->php(), 'tests/Concurrency/checkout-worker.php', (string) $user->id, sprintf('%.6F', $startAt)]);
            }
        })->start()->wait();

        $outputs = collect($results->collect())->map(function ($result) {
            $this->assertTrue($result->successful(), $result->errorOutput());

            return trim($result->output());
        });

        $this->assertCount(1, $outputs->filter(fn (string $o) => str_starts_with($o, 'ok ')), $outputs->implode(' | '));
        $this->assertCount(self::CLIENTS - 1, $outputs->filter(fn (string $o) => $o === 'conflict'));
        $this->assertSame(1, Reservation::query()->count());
        $this->assertSame(1, (int) ReservationItem::query()->sum('quantity'));
    }

    /** O mesmo PHP (e php.ini) que corre os testes. @return array<int, string> */
    private function php(): array
    {
        $ini = php_ini_loaded_file();

        return $ini && php_ini_scanned_files() === false ? [PHP_BINARY, '-n', '-c', $ini] : [PHP_BINARY];
    }

    /** Base de dados de testes (phpunit.xml) para os processos filhos. @return array<string, string> */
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
        ];
    }
}
