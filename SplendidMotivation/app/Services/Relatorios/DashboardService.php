<?php

namespace App\Services\Relatorios;

use App\Models\Reservation;
use App\Services\Equipamentos\EquipamentoStatsService;
use App\Services\Reservas\ReservaService;
use App\Services\Reservas\ReservaStatsService;
use App\Services\Utilizadores\UtilizadoresStatsService;
use App\Support\Relatorios\Comparacao;
use App\Support\Relatorios\Periodo;
use Illuminate\Support\Facades\Cache;

/**
 * Dashboard do Admin (relatoriosopenapi_1.yaml: GET /dashboard): atividade do site no período —
 * clientes novos, reservas por mês, mês com mais reservas, equipamentos mais reservados, ocupação de hoje
 * e reservas recentes. Com um equipamento escolhido, as reservas, a ocupação e as recentes são só dele.
 *
 * Process API: junta os agregados de Utilizadores, Reservas e Equipamentos (cada um lê as suas tabelas).
 */
class DashboardService
{
    public function __construct(
        private readonly UtilizadoresStatsService $utilizadores,
        private readonly ReservaStatsService $reservas,
        private readonly EquipamentoStatsService $equipamentos,
    ) {}

    /** @return array<string, mixed> */
    public function build(Periodo $periodo, ?int $equipmentId = null): array
    {
        return Cache::remember(
            "relatorios:dashboard:{$periodo->cacheKey()}:".($equipmentId ?? 'todos'),
            (int) config('relatorios.cache_seconds'),
            fn () => $this->compute($periodo, $equipmentId),
        );
    }

    /** @return array<string, mixed> */
    private function compute(Periodo $periodo, ?int $equipmentId): array
    {
        $previous = $periodo->previous();
        $byMonth = $this->reservas->countByMonth($periodo, $equipmentId);
        $usersByMonth = $this->utilizadores->newClientsByMonth($periodo);
        $top = $this->reservas->topEquipmentByReservations($periodo);
        $recent = $this->reservas->recent(5, $equipmentId);

        $names = $this->equipamentos->details([
            ...array_keys($top),
            ...$recent->flatMap(fn (Reservation $r) => $r->items->pluck('equipment_id'))->all(),
            ...($equipmentId ? [$equipmentId] : []),
        ]);
        $name = fn (int $id) => $names[$id]['name'] ?? __('Equipamento');

        $rented = $this->reservas->unitsRentedOn(EquipamentoStatsService::today(), $equipmentId);
        $units = $this->equipamentos->totalUnits($equipmentId);
        $best = Comparacao::bestMonth($byMonth);
        $topId = array_key_first($top);

        return [
            'period' => $this->period($periodo),
            'equipment' => $equipmentId ? ['id' => $equipmentId, 'name' => $name($equipmentId)] : null,
            'new_users' => Comparacao::of($this->utilizadores->newClients($periodo), $this->utilizadores->newClients($previous)),
            'reservations' => Comparacao::of($this->reservas->count($periodo, $equipmentId), $this->reservas->count($previous, $equipmentId)),
            'active_reservations' => $this->reservas->active($equipmentId),
            'rented_units_today' => $rented,
            'total_units' => $units,
            'occupancy_rate' => $units > 0 ? round($rented * 100 / $units, 1) : 0.0,
            'monthly_reservations' => self::series($byMonth, 'count'),
            'monthly_new_users' => self::series($usersByMonth, 'count'),
            'best_month' => $best ? ['month' => $best['month'], 'count' => $best['value']] : null,
            'top_equipment' => $topId !== null ? ['equipment_id' => $topId, 'equipment_name' => $name($topId), 'reservations_count' => $top[$topId]] : null,
            'most_reserved' => array_map(
                fn (int $id, int $count) => ['equipment_id' => $id, 'equipment_name' => $name($id), 'reservations_count' => $count],
                array_keys($top),
                $top,
            ),
            'recent_reservations' => $recent->map(fn (Reservation $r) => [
                'id' => $r->id,
                'reference' => ReservaService::reference($r->id),
                'client_name' => (string) ($r->user?->name ?? __('Cliente')),
                'equipment_summary' => $r->items->map(fn ($i) => $name((int) $i->equipment_id).($i->quantity > 1 ? ' ×'.$i->quantity : ''))->implode(' · '),
                'start_date' => $r->items->map(fn ($i) => $i->start_date?->toDateString())->filter()->min(),
                'end_date' => $r->items->map(fn ($i) => $i->end_date?->toDateString())->filter()->max(),
                'status' => $r->status,
                'total_amount' => round((float) $r->total_amount, 2),
            ])->values()->all(),
        ];
    }

    /** @return array{key: string, from: string, to: string, label: string} */
    public static function period(Periodo $periodo): array
    {
        return [
            'key' => $periodo->key,
            'from' => $periodo->from->toDateString(),
            'to' => $periodo->to->toDateString(),
            'label' => $periodo->label(),
        ];
    }

    /**
     * @param  array<string, float|int>  $byMonth
     * @return array<int, array<string, float|int|string>>
     */
    public static function series(array $byMonth, string $field): array
    {
        return array_map(fn ($month, $value) => ['month' => $month, $field => $value], array_keys($byMonth), $byMonth);
    }
}
