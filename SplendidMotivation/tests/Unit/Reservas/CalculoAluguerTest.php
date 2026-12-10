<?php

namespace Tests\Unit\Reservas;

use App\Services\Reservas\CarrinhoService;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regra de negócio: total do aluguer = daily_rate × dias × quantidade, com dias = todos os dias escolhidos, incluindo o primeiro e o último (mínimo 1),
 * mais a entrega, o IVA (sobre aluguer + entrega) e a caução (sem IVA).
 */
class CalculoAluguerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['pagamentos.checkout.tax_rate' => 23]);
    }

    /** @return array<string, array{string, string, int}> */
    public static function intervalos(): array
    {
        return [
            'três dias' => ['2026-12-10', '2026-12-12', 3],
            'dois dias seguidos' => ['2026-12-10', '2026-12-11', 2],
            'um só dia conta 1' => ['2026-12-10', '2026-12-10', 1],
            'muda de mês' => ['2026-12-31', '2027-01-02', 3],
            'ano bissexto' => ['2028-02-28', '2028-03-01', 3],
            'horas não contam' => ['2026-12-10 18:00', '2026-12-11 08:00', 2],
            'datas trocadas contam 1' => ['2026-12-13', '2026-12-10', 1],
        ];
    }

    #[DataProvider('intervalos')]
    public function test_rental_days_counts_every_chosen_day_including_first_and_last(string $start, string $end, int $days): void
    {
        $this->assertSame($days, CarrinhoService::rentalDays($start, $end));
    }

    public function test_rental_days_ignores_the_daylight_saving_change_in_the_azores(): void
    {
        // Em 2026-03-29 a hora muda nos Açores: esse dia tem 23 h, mas continua a contar como 1 dia (28, 29 e 30 = 3).
        $start = Carbon::parse('2026-03-28', 'Atlantic/Azores');
        $end = Carbon::parse('2026-03-30', 'Atlantic/Azores');

        $this->assertSame(3, CarrinhoService::rentalDays($start, $end));
    }

    public function test_financial_summary_multiplies_daily_rate_by_days_and_quantity(): void
    {
        $summary = CarrinhoService::financialSummary([
            // 50 € × 3 dias × 2 unidades = 300 €; caução 100 € × 2 = 200 €
            ['daily_rate' => 50.0, 'security_deposit' => 100.0, 'quantity' => 2, 'start_date' => '2026-12-10', 'end_date' => '2026-12-12'],
            // 12,50 € × 1 dia (mesmo dia) × 1 = 12,50 €; sem caução
            ['daily_rate' => 12.5, 'security_deposit' => 0.0, 'quantity' => 1, 'start_date' => '2026-12-10', 'end_date' => '2026-12-10'],
        ], 17.5);

        $this->assertSame([
            'subtotal' => 312.5,
            'delivery_fee' => 17.5,
            'deposit_amount' => 200.0,
            'tax_rate' => 23.0,
            'vat_amount' => 75.9,        // 23 % de (312,50 + 17,50); a caução não paga IVA
            'total_amount' => 605.9,     // 312,50 + 17,50 + 75,90 + 200
        ], $summary);
    }

    public function test_each_line_is_rounded_to_cents(): void
    {
        $summary = CarrinhoService::financialSummary([
            ['daily_rate' => 33.333, 'security_deposit' => 0.0, 'quantity' => 1, 'start_date' => '2026-12-10', 'end_date' => '2026-12-12'],
        ]);

        $this->assertSame(100.0, $summary['subtotal']);
        $this->assertSame(23.0, $summary['vat_amount']);
        $this->assertSame(123.0, $summary['total_amount']);
    }

    public function test_empty_cart_costs_nothing(): void
    {
        $summary = CarrinhoService::financialSummary([]);

        $this->assertSame(0.0, $summary['subtotal']);
        $this->assertSame(0.0, $summary['vat_amount']);
        $this->assertSame(0.0, $summary['total_amount']);
    }

    public function test_tax_rate_comes_from_the_configuration(): void
    {
        config(['pagamentos.checkout.tax_rate' => 16]); // IVA dos Açores

        $summary = CarrinhoService::summaryFromParts(100.0, 0.0, 50.0);

        $this->assertSame(16.0, $summary['tax_rate']);
        $this->assertSame(16.0, $summary['vat_amount']);
        $this->assertSame(166.0, $summary['total_amount']);
    }
}
