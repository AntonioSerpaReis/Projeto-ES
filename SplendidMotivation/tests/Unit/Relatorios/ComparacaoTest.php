<?php

namespace Tests\Unit\Relatorios;

use App\Support\Relatorios\Comparacao;
use PHPUnit\Framework\TestCase;

/** Variação face ao período anterior e mês com mais reservas (Dashboard e Relatórios do Admin). */
class ComparacaoTest extends TestCase
{
    public function test_growth_is_the_percentage_change_rounded_to_one_decimal(): void
    {
        $this->assertSame(50.0, Comparacao::of(150, 100)['growth_percentage']);
        $this->assertSame(-50.0, Comparacao::of(50, 100)['growth_percentage']);
        $this->assertSame(-66.7, Comparacao::of(1, 3)['growth_percentage']);
        $this->assertSame(0.0, Comparacao::of(7, 7)['growth_percentage']);
    }

    public function test_keeps_both_values(): void
    {
        $this->assertSame(
            ['value' => 1234.5, 'previous' => 1000.0, 'growth_percentage' => 23.5],
            Comparacao::of(1234.5, 1000.0),
        );
    }

    public function test_growth_is_null_without_a_previous_value(): void
    {
        // Sem base de comparação não se divide por zero nem se inventa "+100 %".
        $this->assertNull(Comparacao::of(5, 0)['growth_percentage']);
        $this->assertNull(Comparacao::of(0, 0)['growth_percentage']);
    }

    public function test_best_month_is_the_highest_value(): void
    {
        $this->assertSame(
            ['month' => '2026-11', 'value' => 9],
            Comparacao::bestMonth(['2026-10' => 3, '2026-11' => 9, '2026-12' => 4]),
        );
    }

    public function test_best_month_keeps_the_first_on_a_tie(): void
    {
        $this->assertSame(
            ['month' => '2026-10', 'value' => 5],
            Comparacao::bestMonth(['2026-10' => 5, '2026-11' => 5]),
        );
    }

    public function test_best_month_is_null_without_activity(): void
    {
        $this->assertNull(Comparacao::bestMonth(['2026-10' => 0, '2026-11' => 0]));
        $this->assertNull(Comparacao::bestMonth([]));
    }
}
