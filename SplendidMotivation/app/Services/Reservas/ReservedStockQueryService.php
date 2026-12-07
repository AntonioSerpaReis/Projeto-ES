<?php

namespace App\Services\Reservas;

use App\Models\ReservationItem;
use Carbon\CarbonPeriod;

/**
 * Stock reservado de um equipamento num período, para outros domínios (o catálogo não lê
 * `reservations`/`reservation_items` diretamente). Os fragmentos SQL são correlacionados
 * com a tabela `equipment` (alias/tabela `equipment` na consulta externa).
 *
 * Intervalo inclusivo: uma reserva de 12 a 15 ocupa também o dia 15 (margem para atrasos
 * na devolução). Há conflito quando `start_date <= fim_pedido AND end_date >= inicio_pedido`.
 */
class ReservedStockQueryService
{
    /**
     * Quantidade reservada no período. Contam os estados ativos (ReservationQueryService::ACTIVE_STATUSES),
     * exceto `pending` com o bloqueio de checkout (`expires_at`) já expirado.
     *
     * @return array{0: string, 1: array<int, mixed>} [sql, bindings]
     */
    public function reservedQuantitySql(string $startDate, string $endDate): array
    {
        [$activeSql, $activeBindings] = $this->activeReservationSql();

        $sql = '(SELECT COALESCE(SUM(ri.quantity), 0) FROM reservation_items ri'
            .' JOIN reservations r ON r.id = ri.reservation_id'
            .' WHERE ri.equipment_id = equipment.id'
            ." AND {$activeSql}"
            .' AND ri.start_date <= ? AND ri.end_date >= ?)';

        return [$sql, array_merge($activeBindings, [$endDate, $startDate])];
    }

    /**
     * Popularidade (ordenação "Mais populares"): número de linhas de reserva não canceladas.
     *
     * @return array{0: string, 1: array<int, mixed>} [sql, bindings]
     */
    public function popularitySql(): array
    {
        return [
            '(SELECT COUNT(*) FROM reservation_items ri JOIN reservations r ON r.id = ri.reservation_id'
            ." WHERE ri.equipment_id = equipment.id AND r.status <> 'cancelled')",
            [],
        ];
    }

    /** Alugueres concluídos de um equipamento (detalhe: "N alugueres concluídos"). */
    public function completedRentalsCount(int $equipmentId): int
    {
        return ReservationItem::query()
            ->where('equipment_id', $equipmentId)
            ->whereHas('reservation', fn ($q) => $q->where('status', 'completed'))
            ->count();
    }

    /**
     * Quantidade reservada por dia, entre $from e $to (inclusive).
     *
     * @return array<string, int> [AAAA-MM-DD => quantidade]
     */
    public function reservedByDay(int $equipmentId, string $from, string $to): array
    {
        $items = ReservationItem::query()
            ->where('equipment_id', $equipmentId)
            ->where('start_date', '<=', $to)
            ->where('end_date', '>=', $from)
            ->whereHas('reservation', fn ($q) => $this->scopeActive($q))
            ->get(['start_date', 'end_date', 'quantity']);

        $days = [];
        foreach ($items as $item) {
            $start = max($item->start_date->toDateString(), $from);
            $end = min($item->end_date->toDateString(), $to);

            foreach (CarbonPeriod::create($start, $end) as $day) {
                $key = $day->toDateString();
                $days[$key] = ($days[$key] ?? 0) + $item->quantity;
            }
        }

        return $days;
    }

    /**
     * Reservas de um equipamento que tocam o período (calendário do Admin): as que ocupam stock (ativas)
     * e as já concluídas (histórico). Uma reserva com várias linhas do mesmo equipamento aparece uma vez.
     *
     * @return list<array{reservation_id: int, user_id: int, status: string, start: string, end: string, quantity: int}>
     */
    public function bookingsForEquipment(int $equipmentId, string $from, string $to): array
    {
        $items = ReservationItem::query()
            ->with('reservation:id,user_id,status')
            ->where('equipment_id', $equipmentId)
            ->where('start_date', '<=', $to)
            ->where('end_date', '>=', $from)
            ->whereHas('reservation', fn ($q) => $q->where(fn ($q) => $this->scopeActive($q))->orWhere('status', 'completed'))
            ->orderBy('start_date')
            ->get(['reservation_id', 'start_date', 'end_date', 'quantity']);

        return $items->groupBy('reservation_id')->map(fn ($rows) => [
            'reservation_id' => (int) $rows->first()->reservation_id,
            'user_id' => (int) $rows->first()->reservation->user_id,
            'status' => (string) $rows->first()->reservation->status,
            'start' => $rows->min(fn ($r) => $r->start_date->toDateString()),
            'end' => $rows->max(fn ($r) => $r->end_date->toDateString()),
            'quantity' => (int) $rows->sum('quantity'),
        ])->values()->all();
    }

    /**
     * Reservas ativas que ainda não terminaram, por equipamento (aviso antes de desativar).
     *
     * @param  array<int, int>  $equipmentIds
     * @return array<int, array{count: int, first: array{id: int, start_date: string, end_date: string}}>
     */
    public function upcomingByEquipment(array $equipmentIds): array
    {
        if ($equipmentIds === []) {
            return [];
        }

        return ReservationItem::query()
            ->whereIn('equipment_id', $equipmentIds)
            ->where('end_date', '>=', now()->toDateString())
            ->whereHas('reservation', fn ($q) => $this->scopeActive($q))
            ->orderBy('start_date')
            ->get(['equipment_id', 'reservation_id', 'start_date', 'end_date'])
            ->groupBy('equipment_id')
            ->map(fn ($items) => [
                'count' => $items->pluck('reservation_id')->unique()->count(),
                'first' => [
                    'id' => $items->first()->reservation_id,
                    'start_date' => $items->first()->start_date->toDateString(),
                    'end_date' => $items->first()->end_date->toDateString(),
                ],
            ])
            ->all();
    }

    /**
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function activeReservationSql(): array
    {
        $statuses = ReservationQueryService::ACTIVE_STATUSES;
        $in = implode(',', array_fill(0, count($statuses), '?'));

        return [
            "r.status IN ({$in}) AND (r.status <> 'pending' OR r.expires_at IS NULL OR r.expires_at > ?)",
            array_merge($statuses, [now()->toDateTimeString()]),
        ];
    }

    private function scopeActive($query): void
    {
        $query->whereIn('status', ReservationQueryService::ACTIVE_STATUSES)
            ->where(fn ($q) => $q->where('status', '<>', 'pending')
                ->orWhereNull('expires_at')
                ->orWhere('expires_at', '>', now()));
    }
}
