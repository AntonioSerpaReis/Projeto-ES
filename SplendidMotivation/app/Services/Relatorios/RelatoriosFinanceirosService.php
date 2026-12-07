<?php

namespace App\Services\Relatorios;

use App\Services\Equipamentos\EquipamentoStatsService;
use App\Services\Logistica\DevolucaoStatsService;
use App\Services\Pagamentos\PagamentoStatsService;
use App\Services\Reservas\ReservaService;
use App\Services\Reservas\ReservaStatsService;
use App\Support\Relatorios\Comparacao;
use App\Support\Relatorios\Periodo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Relatórios financeiros do Admin (relatoriosopenapi_1.yaml: GET /relatorios-financeiros).
 *
 * Faturado = aluguer pago das encomendas não canceladas (as canceladas foram reembolsadas) + taxas de
 * atraso e danos cobrados na devolução. A caução não é receita; só a parte retida (atraso/danos) conta.
 * Com um equipamento escolhido, o faturado é a parte desse equipamento nas encomendas (preço diário × dias
 * × quantidade, com IVA) e os outros valores são das encomendas que o incluem.
 *
 * Process API: junta os agregados de Pagamentos, Reservas, Logística e Equipamentos.
 */
class RelatoriosFinanceirosService
{
    public function __construct(
        private readonly PagamentoStatsService $pagamentos,
        private readonly ReservaStatsService $reservas,
        private readonly ReservaService $reservaService,
        private readonly DevolucaoStatsService $devolucoes,
        private readonly EquipamentoStatsService $equipamentos,
    ) {}

    /** @return array<string, mixed> */
    public function build(Periodo $periodo, ?int $equipmentId = null, int $movements = 50): array
    {
        return Cache::remember(
            "relatorios:financeiros:{$periodo->cacheKey()}:".($equipmentId ?? 'todos').":{$movements}",
            (int) config('relatorios.cache_seconds'),
            fn () => $this->compute($periodo, $equipmentId, $movements),
        );
    }

    /** @return array<string, mixed> */
    private function compute(Periodo $periodo, ?int $equipmentId, int $movementsLimit): array
    {
        $ids = $equipmentId ? $this->reservas->idsWithEquipment($equipmentId) : null;
        $revenue = $this->revenue($periodo, $equipmentId);
        $previous = $this->revenue($periodo->previous(), $equipmentId);
        $thisMonth = $this->revenue(Periodo::make('1_month'), $equipmentId);
        $fees = $this->devolucoes->totals($periodo, $ids);
        $losses = $this->equipamentos->maintenanceLosses($periodo, $equipmentId);

        $items = $this->reservas->itemRevenue($periodo);
        $byEquipment = $items->groupBy('equipment_id')->map(fn (Collection $rows) => round((float) $rows->sum('amount'), 2))->sortDesc();
        $details = $this->equipamentos->details([...$byEquipment->keys()->all(), ...($equipmentId ? [$equipmentId] : [])]);

        $largestId = $revenue['by_reservation']->sortDesc()->keys()->first();
        $best = Comparacao::bestMonth($revenue['by_month']);
        $movements = $this->movements($periodo, $movementsLimit, $ids);

        return [
            'period' => DashboardService::period($periodo),
            'equipment' => $equipmentId ? ['id' => $equipmentId, 'name' => $details[$equipmentId]['name'] ?? __('Equipamento')] : null,
            'kpis' => [
                'total_revenue' => [
                    'amount' => $revenue['total'],
                    'previous' => $previous['total'],
                    'growth_percentage' => Comparacao::of($revenue['total'], $previous['total'])['growth_percentage'],
                ],
                'revenue_this_month' => ['amount' => $thisMonth['total']],
                'largest_order' => $largestId === null ? null : [
                    'reservations_id' => (int) $largestId,
                    'order_reference' => ReservaService::reference((int) $largestId),
                    'amount' => $revenue['by_reservation'][$largestId],
                ],
                'maintenance_losses' => [
                    'amount' => $losses['total'],
                    'repair_costs' => $losses['repair_costs'],
                    'lost_rentals' => $losses['lost_rentals'],
                ],
                'retained_deposits' => ['amount' => $fees['retained'], 'devolutions_count' => $fees['retained_count']],
                'late_fees' => ['amount' => $fees['late_fees'], 'late_returns_count' => $fees['late_count']],
                'damage_fees' => ['amount' => $fees['damage_fees'], 'damaged_items_count' => $fees['damaged_items']],
                'refunds' => [
                    'amount' => $this->pagamentos->refunds($periodo, $ids),
                    'cancellations_count' => $this->reservas->cancelled($periodo, $equipmentId),
                ],
            ],
            'monthly_revenue' => DashboardService::series($revenue['by_month'], 'amount'),
            'best_month' => $best ? ['month' => $best['month'], 'amount' => $best['value']] : null,
            'category_revenue_share' => $this->categoryShare($items, $details, $revenue['total']),
            'top_equipment_revenue' => $byEquipment->take(5)->map(fn (float $amount, int $id) => [
                'equipment_id' => $id,
                'equipment_name' => $details[$id]['name'] ?? __('Equipamento'),
                'revenue' => $amount,
            ])->values()->all(),
            'recent_movements' => $movements,
        ];
    }

    /**
     * Faturado no período: total, por mês e por encomenda.
     *
     * @return array{total: float, by_month: array<string, float>, by_reservation: Collection<int, float>}
     */
    private function revenue(Periodo $periodo, ?int $equipmentId): array
    {
        $byMonth = array_fill_keys($periodo->months(), 0.0);

        if ($equipmentId !== null) {
            $rows = $this->reservas->itemRevenue($periodo, $equipmentId);
        } else {
            $rows = $this->pagamentos->paidByReservation($periodo);
            $statuses = $this->reservaService->statusesByIds($rows->pluck('reservation_id')->all());
            $rows = $rows->reject(fn (array $r) => ($statuses[$r['reservation_id']] ?? null) === 'cancelled')->values();

            foreach ($this->devolucoes->feesByMonth($periodo) as $month => $amount) {
                $byMonth[$month] = round(($byMonth[$month] ?? 0) + $amount, 2);
            }
        }

        foreach ($rows as $r) {
            if (isset($byMonth[$r['month']])) {
                $byMonth[$r['month']] = round($byMonth[$r['month']] + $r['amount'], 2);
            }
        }

        return [
            'total' => round(array_sum($byMonth), 2),
            'by_month' => $byMonth,
            'by_reservation' => $rows->groupBy('reservation_id')->map(fn (Collection $g) => round((float) $g->sum('amount'), 2)),
        ];
    }

    /**
     * Percentagem de cada categoria na receita de aluguer dos itens; o valor é essa percentagem do faturado,
     * para a soma bater com o total.
     *
     * @param  Collection<int, array{equipment_id: int, amount: float}>  $items
     * @param  array<int, array{name: string, category_id: int|null, category_name: string}>  $details
     * @return array<int, array{category_id: int|null, category_name: string, amount: float, percentage: float}>
     */
    private function categoryShare(Collection $items, array $details, float $total): array
    {
        $sum = (float) $items->sum('amount');
        if ($sum <= 0) {
            return [];
        }

        return $items
            ->groupBy(fn (array $i) => $details[$i['equipment_id']]['category_id'] ?? 0)
            ->map(function (Collection $rows, $categoryId) use ($details, $sum, $total) {
                $share = (float) $rows->sum('amount') / $sum;

                return [
                    'category_id' => $categoryId ?: null,
                    'category_name' => $details[$rows->first()['equipment_id']]['category_name'] ?? __('Sem categoria'),
                    'amount' => round($share * $total, 2),
                    'percentage' => round($share * 100, 1),
                ];
            })
            ->sortByDesc('percentage')
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function movements(Periodo $periodo, int $limit, ?array $ids): array
    {
        $rows = $this->pagamentos->movements($periodo, $limit, $ids);
        $statuses = $this->reservaService->statusesByIds($rows->pluck('reservations_id')->all());

        return $rows->map(fn (array $m) => $m + [
            'order_reference' => ReservaService::reference($m['reservations_id']),
            'method_label' => PagamentoStatsService::methodLabel($m['payment_method']),
            // reembolso de uma reserva concluída = caução devolvida no acerto
            'type_label' => $m['type'] === 'refund' && ($statuses[$m['reservations_id']] ?? null) === 'completed'
                ? __('Caução devolvida')
                : $m['label'],
        ])->map(fn (array $m) => collect($m)->except('label')->all())->values()->all();
    }
}
