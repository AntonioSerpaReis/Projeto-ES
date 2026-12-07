<?php

namespace App\Services\Logistica;

use App\Models\Devolution;
use App\Models\DevolutionItem;
use App\Support\Relatorios\Periodo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Agregados das devoluções para os relatórios do Admin (pela data de devolução). Só lê `devolutions`,
 * `devolution_items` e `rentals`.
 */
class DevolucaoStatsService
{
    /**
     * @param  array<int, int>|null  $reservationIds  só estas encomendas
     * @return array{retained: float, retained_count: int, late_fees: float, late_count: int, damage_fees: float, damaged_items: int}
     */
    public function totals(Periodo $periodo, ?array $reservationIds = null): array
    {
        $rows = $this->query($periodo, $reservationIds)->get(['id', 'late_fee', 'damage_fee', 'deposit_retained_amount']);

        return [
            'retained' => round((float) $rows->sum('deposit_retained_amount'), 2),
            'retained_count' => $rows->filter(fn ($d) => (float) $d->deposit_retained_amount > 0)->count(),
            'late_fees' => round((float) $rows->sum('late_fee'), 2),
            'late_count' => $rows->filter(fn ($d) => (float) $d->late_fee > 0)->count(),
            'damage_fees' => round((float) $rows->sum('damage_fee'), 2),
            'damaged_items' => (int) DevolutionItem::query()
                ->whereIn('devolutions_id', $rows->pluck('id'))
                ->where('condition_status', 'damaged')
                ->sum('quantity'),
        ];
    }

    /**
     * Taxas de atraso + danos cobrados por mês (entram na faturação).
     *
     * @param  array<int, int>|null  $reservationIds
     * @return array<string, float> [AAAA-MM => valor]
     */
    public function feesByMonth(Periodo $periodo, ?array $reservationIds = null): array
    {
        $months = array_fill_keys($periodo->months(), 0.0);

        $this->query($periodo, $reservationIds)->get(['returned_at', 'late_fee', 'damage_fee'])->each(function ($d) use (&$months) {
            $month = Periodo::monthOf($d->returned_at);
            if (isset($months[$month])) {
                $months[$month] = round($months[$month] + (float) $d->late_fee + (float) $d->damage_fee, 2);
            }
        });

        return $months;
    }

    private function query(Periodo $periodo, ?array $reservationIds): Builder
    {
        return Devolution::query()
            ->whereBetween('returned_at', $periodo->utc())
            ->when($reservationIds !== null, fn (Builder $q) => $q->whereHas('rental', fn (Builder $r) => $r->whereIn('reservation_id', $reservationIds)));
    }
}
