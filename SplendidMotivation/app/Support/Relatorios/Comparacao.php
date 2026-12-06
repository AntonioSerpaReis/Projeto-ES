<?php

namespace App\Support\Relatorios;

/** Valor do período comparado com o período anterior. */
final class Comparacao
{
    /**
     * @return array{value: float|int, previous: float|int, growth_percentage: float|null} null quando não há base de comparação
     */
    public static function of(float|int $current, float|int $previous): array
    {
        return [
            'value' => $current,
            'previous' => $previous,
            'growth_percentage' => $previous > 0 ? round(($current - $previous) * 100 / $previous, 1) : null,
        ];
    }

    /**
     * Mês com o maior valor (o primeiro, em caso de empate), ou null se todos forem 0.
     *
     * @param  array<string, float|int>  $byMonth
     * @return array{month: string, value: float|int}|null
     */
    public static function bestMonth(array $byMonth): ?array
    {
        $best = null;
        foreach ($byMonth as $month => $value) {
            if ($value > 0 && ($best === null || $value > $best['value'])) {
                $best = ['month' => $month, 'value' => $value];
            }
        }

        return $best;
    }
}
