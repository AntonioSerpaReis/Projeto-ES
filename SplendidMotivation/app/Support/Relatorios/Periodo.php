<?php

namespace App\Support\Relatorios;

use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Período de um relatório no fuso de apresentação (APP_DISPLAY_TIMEZONE): os meses contam a partir do
 * mês atual (`6_months` = este mês e os 5 anteriores), `year_to_date` desde 1 de janeiro e `custom`
 * entre duas datas. Termina sempre no fim do último dia.
 */
final class Periodo
{
    public const OPTIONS = [
        '1_month' => 'Este mês',
        '3_months' => 'Últimos 3 meses',
        '6_months' => 'Últimos 6 meses',
        '8_months' => 'Últimos 8 meses',
        '12_months' => 'Últimos 12 meses',
        'year_to_date' => 'Este ano',
        'custom' => 'Personalizado',
    ];

    private const MONTHS = ['1_month' => 1, '3_months' => 3, '6_months' => 6, '8_months' => 8, '12_months' => 12];

    private function __construct(
        public readonly string $key,
        public readonly Carbon $from,
        public readonly Carbon $to,
    ) {}

    /** @throws InvalidArgumentException opção desconhecida ou datas em falta no `custom` */
    public static function make(string $key, ?string $from = null, ?string $to = null): self
    {
        $tz = (string) config('app.display_timezone');
        $today = now($tz);

        return match (true) {
            isset(self::MONTHS[$key]) => new self($key, $today->copy()->startOfMonth()->subMonthsNoOverflow(self::MONTHS[$key] - 1), $today->copy()->endOfDay()),
            $key === 'year_to_date' => new self($key, $today->copy()->startOfYear(), $today->copy()->endOfDay()),
            $key === 'custom' && $from !== null && $to !== null => new self(
                $key,
                Carbon::createFromFormat('!Y-m-d', $from, $tz),
                Carbon::createFromFormat('!Y-m-d', $to, $tz)->endOfDay(),
            ),
            default => throw new InvalidArgumentException("Período inválido: {$key}"),
        };
    }

    /** O período imediatamente anterior, com o mesmo tamanho (para as comparações "vs. período anterior"). */
    public function previous(): self
    {
        if (isset(self::MONTHS[$this->key])) {
            $months = self::MONTHS[$this->key];

            return new self($this->key, $this->from->copy()->subMonthsNoOverflow($months), $this->from->copy()->subSecond());
        }

        if ($this->key === 'year_to_date') {
            return new self($this->key, $this->from->copy()->subYear(), $this->to->copy()->subYear());
        }

        $days = (int) $this->from->diffInDays($this->to->copy()->startOfDay()) + 1;

        return new self($this->key, $this->from->copy()->subDays($days), $this->from->copy()->subSecond());
    }

    /** Limites em UTC, para as consultas (a base de dados guarda em UTC). @return array{0: Carbon, 1: Carbon} */
    public function utc(): array
    {
        return [$this->from->copy()->utc(), $this->to->copy()->utc()];
    }

    /** Meses do período, por ordem (AAAA-MM). @return array<int, string> */
    public function months(): array
    {
        $months = [];
        for ($m = $this->from->copy()->startOfMonth(); $m->lte($this->to); $m->addMonthNoOverflow()) {
            $months[] = $m->format('Y-m');
        }

        return $months;
    }

    /** Mês (AAAA-MM) de uma data guardada em UTC, no fuso de apresentação. */
    public static function monthOf(Carbon|string $at): string
    {
        return Carbon::parse($at, 'UTC')->setTimezone((string) config('app.display_timezone'))->format('Y-m');
    }

    /** "Últimos 6 meses" ou "01/12/2026 – 06/12/2026". */
    public function label(): string
    {
        return $this->key === 'custom'
            ? $this->from->format('d/m/Y').' – '.$this->to->format('d/m/Y')
            : self::OPTIONS[$this->key];
    }

    /** Chave para a cache dos agregados. */
    public function cacheKey(): string
    {
        return $this->key.':'.$this->from->format('Ymd').'-'.$this->to->format('Ymd');
    }
}
