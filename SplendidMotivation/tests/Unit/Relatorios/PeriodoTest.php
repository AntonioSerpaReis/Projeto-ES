<?php

namespace Tests\Unit\Relatorios;

use App\Support\Relatorios\Periodo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\TestCase;

class PeriodoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.display_timezone' => 'Atlantic/Azores']);
        $this->travelTo(Carbon::parse('2026-12-06 10:00', 'Atlantic/Azores'));
    }

    public function test_months_count_from_the_current_month(): void
    {
        $p = Periodo::make('6_months');

        $this->assertSame('2026-07-01 00:00:00', $p->from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-06 23:59:59', $p->to->format('Y-m-d H:i:s'));
        $this->assertSame(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], $p->months());
        $this->assertSame('Últimos 6 meses', $p->label());

        $prev = $p->previous();
        $this->assertSame(['2026-01-01', '2026-06-30'], [$prev->from->toDateString(), $prev->to->toDateString()]);
    }

    public function test_year_to_date_and_custom(): void
    {
        $ytd = Periodo::make('year_to_date');
        $this->assertSame('2026-01-01', $ytd->from->toDateString());
        $this->assertSame('2025-01-01', $ytd->previous()->from->toDateString());

        $custom = Periodo::make('custom', '2026-11-01', '2026-11-10');
        $this->assertSame('01/11/2026 – 10/11/2026', $custom->label());
        $this->assertSame(['2026-10-22', '2026-10-31'], [$custom->previous()->from->toDateString(), $custom->previous()->to->toDateString()]);
    }

    public function test_utc_bounds_and_month_of_a_utc_date(): void
    {
        [$from] = Periodo::make('1_month')->utc();
        $this->assertSame('2026-12-01 01:00:00', $from->format('Y-m-d H:i:s')); // Açores = UTC−1
        $this->assertSame('2026-11', Periodo::monthOf('2026-12-01 00:30:00')); // 30 nov, 23:30 nos Açores
    }

    public function test_invalid_options(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Periodo::make('custom');
    }
}
