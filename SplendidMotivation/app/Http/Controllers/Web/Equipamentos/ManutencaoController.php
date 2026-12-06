<?php

namespace App\Http\Controllers\Web\Equipamentos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\ListarManutencoesRequest;
use App\Models\Equipment;
use App\Models\Maintenance;
use App\Services\Equipamentos\EquipmentLookupService;
use App\Services\Equipamentos\ManutencaoService;
use App\Services\Logistica\DevolucaoService;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin · Manutenção (ecrã 22, Figma 47:1440): lista com filtros e indicadores. Agendar e concluir gravam
 * pela API (/api/v1/manutencoes); as avarias da devolução entram aqui pela manutenção corretiva que abrem.
 */
class ManutencaoController extends Controller
{
    private const TYPES = ['preventive' => 'Preventiva', 'corrective' => 'Corretiva'];

    private const STATUSES = ['scheduled' => 'Agendada', 'in_progress' => 'Em curso', 'completed' => 'Concluída'];

    public function __construct(
        private readonly ManutencaoService $manutencoes,
        private readonly DevolucaoService $devolucoes,
        private readonly EquipmentLookupService $equipamentos,
    ) {}

    public function index(ListarManutencoesRequest $request): Response
    {
        $metrics = $this->manutencoes->metrics($this->devolucoes->damagedItemIds());
        $list = $this->manutencoes->list($request->filters());
        $cards = $this->equipamentos->cardsByIds($list->pluck('equipment_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
        $tz = (string) config('app.display_timezone');

        return Inertia::render('Admin/Manutencao', [
            'stats' => [
                ['label' => __('Em manutenção'), 'value' => (string) $metrics['under_maintenance'], 'hint' => __('equipamentos indisponíveis')],
                ['label' => __('Agendadas'), 'value' => (string) $metrics['scheduled_next_30_days'], 'hint' => __('próximos 30 dias')],
                ['label' => __('Avarias por resolver'), 'value' => (string) $metrics['unresolved_breakdowns'], 'hint' => __('registadas pelo Staff')],
                ['label' => __('Custo do mês'), 'value' => '€'.number_format($metrics['cost_this_month'], 0, ',', '.'), 'hint' => __('reparações e revisões')],
            ],
            'filters' => [
                'search' => (string) $request->query('search', ''),
                'type' => (string) $request->query('type', ''),
                'status' => (string) $request->query('status', ''),
            ],
            'types' => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys(self::TYPES), self::TYPES),
            'statuses' => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys(self::STATUSES), self::STATUSES),
            'items' => $list->map(fn (Maintenance $m) => [
                'id' => $m->id,
                'equipment' => (string) ($m->getAttribute('equipment_name') ?? __('Equipamento')),
                'image_url' => $cards[$m->equipment_id]['image_url'] ?? null,
                'unit' => trans_choice(':count unidade|:count unidades', (int) $m->quantity),
                'type' => self::TYPES[$m->type] ?? $m->type,
                'reason' => $m->description,
                'start' => self::shortDate($m->started_at, $tz),
                'due' => $m->completed_at ? self::shortDate($m->completed_at, $tz) : ($m->expected_end_at ? self::shortDate($m->expected_end_at, $tz) : '—'),
                'status' => $m->status,
                'status_label' => self::STATUSES[$m->status] ?? $m->status,
                'from_return' => $m->devolution_item_id !== null,
                'started_at' => $m->started_at?->copy()->setTimezone($tz)->format('d/m/Y, H:i'),
                'expected_end_at' => $m->expected_end_at?->copy()->setTimezone($tz)->format('d/m/Y, H:i'),
                'completed_at' => $m->completed_at?->copy()->setTimezone($tz)->format('d/m/Y, H:i'),
                'cost' => $m->cost === null ? null : (float) $m->cost,
            ])->values(),
            'equipment' => Equipment::query()->where('is_active', true)->orderBy('name')
                ->get(['id', 'name', 'stock_total'])
                ->map(fn (Equipment $e) => ['id' => $e->id, 'name' => $e->name, 'stock_total' => (int) $e->stock_total]),
        ]);
    }

    private static function shortDate(?Carbon $at, string $tz): string
    {
        if ($at === null) {
            return '—';
        }

        $months = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        $d = $at->copy()->setTimezone($tz);

        return sprintf('%02d %s', $d->day, $months[$d->month - 1]);
    }
}
