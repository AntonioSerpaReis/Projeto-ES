<?php

namespace App\Http\Controllers\Web\Relatorios;

use App\Http\Controllers\Controller;
use App\Http\Requests\Relatorios\RelatorioRequest;
use App\Services\Equipamentos\EquipamentoStatsService;
use App\Services\Relatorios\DashboardService;
use App\Services\Relatorios\RelatoriosFinanceirosService;
use App\Support\Relatorios\Periodo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin · Dashboard (ecrã 6, atividade do site) e Relatórios financeiros (ecrã 23, dinheiro), com os mesmos
 * dados da API (/api/v1/dashboard e /relatorios-financeiros) e os filtros de período e equipamento.
 */
class RelatoriosController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly RelatoriosFinanceirosService $financeiros,
        private readonly EquipamentoStatsService $equipamentos,
    ) {}

    public function dashboard(RelatorioRequest $request): Response
    {
        $periodo = $request->periodo('6_months');

        return Inertia::render('Admin/Dashboard', [
            'report' => $this->dashboard->build($periodo, $request->equipmentId()),
        ] + $this->filters($request, $periodo));
    }

    public function financeiros(RelatorioRequest $request): Response
    {
        $periodo = $request->periodo('8_months');

        return Inertia::render('Admin/Relatorios', [
            'report' => $this->financeiros->build($periodo, $request->equipmentId()),
        ] + $this->filters($request, $periodo));
    }

    /** @return array{filters: array<string, mixed>, periods: array<int, array{value: string, label: string}>, equipment: array<int, array{id: int, name: string}>, today: string} */
    private function filters(RelatorioRequest $request, Periodo $periodo): array
    {
        return [
            'filters' => [
                'period' => $periodo->key,
                'from' => $periodo->from->toDateString(),
                'to' => $periodo->to->toDateString(),
                'equipment_id' => $request->equipmentId(),
            ],
            'periods' => array_map(fn ($value, $label) => ['value' => $value, 'label' => $label], array_keys(Periodo::OPTIONS), Periodo::OPTIONS),
            'equipment' => $this->equipamentos->options(),
            'today' => EquipamentoStatsService::today()->toDateString(),
        ];
    }
}
