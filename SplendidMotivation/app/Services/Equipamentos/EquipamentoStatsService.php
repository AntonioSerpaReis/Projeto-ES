<?php

namespace App\Services\Equipamentos;

use App\Models\Equipment;
use App\Models\Maintenance;
use App\Support\Relatorios\Periodo;
use Illuminate\Support\Carbon;

/**
 * Agregados de equipamentos para os relatórios do Admin. Só lê `equipment`, `categories` e `maintenances`.
 */
class EquipamentoStatsService
{
    /**
     * Dinheiro perdido em manutenções no período:
     * - custo das reparações e revisões concluídas no período (`maintenances.cost`);
     * - aluguer que se deixou de ganhar (estimativa): unidades × dias em manutenção dentro do período ×
     *   preço diário com IVA. Só conta até hoje (as agendadas para o futuro ainda não custaram nada).
     *
     * @return array{repair_costs: float, lost_rentals: float, total: float}
     */
    public function maintenanceLosses(Periodo $periodo, ?int $equipmentId = null): array
    {
        [$from, $to] = $periodo->utc();
        $tax = 1 + (float) config('pagamentos.checkout.tax_rate') / 100;

        $repairs = (float) Maintenance::query()
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$from, $to])
            ->when($equipmentId, fn ($q) => $q->where('equipment_id', $equipmentId))
            ->sum('cost');

        $tz = (string) config('app.display_timezone');
        $lost = Maintenance::query()
            ->with('equipment:id,daily_rate')
            ->where('started_at', '<=', $to)
            ->where(fn ($q) => $q->whereNull('completed_at')->orWhere('completed_at', '>=', $from))
            ->when($equipmentId, fn ($q) => $q->where('equipment_id', $equipmentId))
            ->get()
            ->sum(function (Maintenance $m) use ($periodo, $tz, $tax) {
                $start = max($m->started_at->copy()->setTimezone($tz)->startOfDay(), $periodo->from->copy()->startOfDay());
                $end = min(($m->completed_at ?? now())->copy()->setTimezone($tz)->startOfDay(), $periodo->to->copy()->startOfDay(), now($tz)->startOfDay());
                $days = $end->lt($start) ? 0 : (int) $start->diffInDays($end) + 1;

                return $days * (int) $m->quantity * (float) ($m->equipment?->daily_rate ?? 0) * $tax;
            });

        return [
            'repair_costs' => round($repairs, 2),
            'lost_rentals' => round($lost, 2),
            'total' => round($repairs + $lost, 2),
        ];
    }

    /** Unidades em stock dos equipamentos ativos (ou de um equipamento). */
    public function totalUnits(?int $equipmentId = null): int
    {
        return (int) Equipment::query()->where('is_active', true)
            ->when($equipmentId, fn ($q) => $q->whereKey($equipmentId))
            ->sum('stock_total');
    }

    /**
     * Nome e categoria de cada equipamento.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{name: string, category_id: int|null, category_name: string}>
     */
    public function details(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Equipment::query()->with('category:id,name')->whereIn('id', array_values(array_unique($ids)))->get(['id', 'name', 'category_id'])
            ->mapWithKeys(fn (Equipment $e) => [$e->id => [
                'name' => $e->name,
                'category_id' => $e->category_id,
                'category_name' => $e->category?->name ?? __('Sem categoria'),
            ]])
            ->all();
    }

    /** Opções do filtro de equipamento (todos, incluindo desativados, por nome). @return array<int, array{id: int, name: string}> */
    public function options(): array
    {
        return Equipment::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Equipment $e) => ['id' => $e->id, 'name' => $e->name])
            ->all();
    }

    public function exists(int $id): bool
    {
        return Equipment::query()->whereKey($id)->exists();
    }

    /** "Hoje" para as contas de ocupação. */
    public static function today(): Carbon
    {
        return now((string) config('app.display_timezone'))->startOfDay();
    }
}
