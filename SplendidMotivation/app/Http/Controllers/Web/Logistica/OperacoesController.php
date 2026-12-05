<?php

namespace App\Http\Controllers\Web\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\PainelEntregasRequest;
use App\Models\Delivery;
use App\Services\Logistica\EntregasStaffService;
use App\Support\DemoData\LogisticaDemo;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Área do Staff (/ops): levantamentos, devoluções e entregas (ecrãs 25, 26, 27, 29, 30).
 * Entregas com dados reais e o caminho mais curto do OpenRouteService; levantamentos e devoluções
 * ainda com dados de exemplo (resto da Fase 7).
 */
class OperacoesController extends Controller
{
    /** Janela de entrega mostrada ao Staff (as do checkout têm 2 horas). */
    private const WINDOW_HOURS = 2;

    public function __construct(private readonly EntregasStaffService $entregasStaff) {}

    public function levantamentos(): Response
    {
        return Inertia::render('Staff/Levantamentos', LogisticaDemo::today());
    }

    public function levantamento(int $reservation): Response
    {
        abort_unless($this->knownId('pickups', $reservation), 404);

        return Inertia::render('Staff/RegistarLevantamento', ['pickup' => LogisticaDemo::pickup($reservation)]);
    }

    public function devolucao(int $rental): Response
    {
        abort_unless($this->knownId('returns', $rental), 404);

        return Inertia::render('Staff/RegistarDevolucao', ['devolution' => LogisticaDemo::devolution($rental)]);
    }

    /** Aba Entregas (ecrã 29): só as entregas do dia, com a sua rota. */
    public function entregas(PainelEntregasRequest $request): Response
    {
        return $this->panel($request, Delivery::TYPE_DELIVERY);
    }

    /** Aba Recolhas: só as recolhas do dia (fim dos eventos), com a sua rota. Mesmo ecrã que as entregas. */
    public function recolhas(PainelEntregasRequest $request): Response
    {
        return $this->panel($request, Delivery::TYPE_COLLECTION);
    }

    private function panel(PainelEntregasRequest $request, string $type): Response
    {
        $order = $request->order();
        $collections = $type === Delivery::TYPE_COLLECTION;
        $plan = $this->entregasStaff->dayPlan($request->user(), $request->day(), $order, $request->boolean('refresh'), $type);
        $route = $plan['route'];
        $today = EntregasStaffService::today();
        $firstPending = collect($route['stops'])->firstWhere('is_delivered', false)['delivery_id'] ?? null;
        $done = $plan['kpis']['deliveries_completed_today'];

        return Inertia::render($collections ? 'Staff/Recolhas' : 'Staff/Entregas', [
            'kind' => $collections ? 'recolhas' : 'entregas',
            'date' => $plan['date'],
            'days' => $this->dayOptions($today, $plan),
            'order' => $order,
            'orders' => [
                ['value' => EntregasStaffService::ORDER_TIME, 'label' => __('Por hora marcada')],
                ['value' => EntregasStaffService::ORDER_OPTIMIZED, 'label' => __('Mais curto (respeita horários)')],
                ['value' => EntregasStaffService::ORDER_DISTANCE, 'label' => __('Mais curto (ignora horários)')],
            ],
            'stats' => $collections ? [
                ['label' => __('Recolhas hoje'), 'value' => (string) $plan['kpis']['collections_today'], 'hint' => __('após os eventos')],
                ['label' => __('Recolhidas'), 'value' => (string) $done, 'hint' => __('vão para as Devoluções')],
                ['label' => __('Próximos 7 dias'), 'value' => (string) $plan['kpis']['next_7_days_total'], 'hint' => __('recolhas agendadas')],
                ['label' => __('Distância hoje'), 'value' => $route['distance_km'] !== null ? self::km($route['distance_km']) : '—', 'hint' => $route['duration_min'] !== null ? __('~:time de condução', ['time' => self::duration($route['duration_min'])]) : __('rota indisponível')],
            ] : [
                ['label' => __('Entregas hoje'), 'value' => (string) $plan['kpis']['deliveries_today'], 'hint' => __(':done entregues', ['done' => $done])],
                ['label' => __('Recolhas hoje'), 'value' => (string) $plan['kpis']['collections_today'], 'hint' => __('na aba Recolhas')],
                ['label' => __('Próximos 7 dias'), 'value' => (string) $plan['kpis']['next_7_days_total'], 'hint' => __('entregas agendadas')],
                ['label' => __('Distância hoje'), 'value' => $route['distance_km'] !== null ? self::km($route['distance_km']) : '—', 'hint' => $route['duration_min'] !== null ? __('~:time de condução', ['time' => self::duration($route['duration_min'])]) : __('rota indisponível')],
            ],
            'stops' => array_map(fn (array $s) => [
                'id' => $s['delivery_id'],
                'order' => $s['stop_number'],
                'window' => $this->window($s['scheduled_at']),
                'type' => $s['type'] === Delivery::TYPE_COLLECTION ? __('Recolha') : __('Entrega'),
                'status' => $s['is_delivered']
                    ? ($s['type'] === Delivery::TYPE_COLLECTION ? __('Recolhida') : __('Entregue'))
                    : ($s['delivery_id'] === $firstPending ? __('Em rota') : __('Agendada')),
                'arrival' => $s['estimated_arrival'] !== null ? __('Chegada prevista às :time', ['time' => Carbon::parse($s['estimated_arrival'])->format('H:i')]) : null,
                'late' => $s['on_time'] === false,
                'number' => $s['reference'],
                'customer' => $s['client_name'],
                'place' => trim($s['address'].', '.$s['city'], ', '),
                'equipment' => $s['equipment_summary'],
                'leg' => $s['leg_distance_km'] !== null ? __(':km · ~:min min desde a paragem anterior', ['km' => self::km($s['leg_distance_km']), 'min' => $s['leg_duration_min']]) : null,
            ], $route['stops']),
            'route' => $route['total_stops'] === 0
                ? ($collections ? __('Sem recolhas neste dia.') : __('Sem entregas neste dia.'))
                : ($route['distance_km'] !== null
                    ? __(':stops · :km · ~:time de condução · :mode', [
                        'stops' => trans_choice(':count paragem|:count paragens', $route['total_stops']),
                        'km' => self::km($route['distance_km']),
                        'time' => self::duration($route['duration_min']),
                        'mode' => match ($order) {
                            EntregasStaffService::ORDER_OPTIMIZED => __('mais curto respeitando as horas (OpenRouteService)'),
                            EntregasStaffService::ORDER_DISTANCE => __('caminho mais curto, sem contar as horas (OpenRouteService)'),
                            default => __('pela hora marcada (OpenRouteService)'),
                        },
                    ])
                    : __('Rota indisponível neste momento: paragens pela hora marcada.')),
            'late_stops' => $route['late_stops'],
            'map' => $route['path'] === null ? null : [
                'origin' => $route['origin'],
                'path' => $route['path'],
                'stops' => array_map(fn (array $s) => ['label' => (string) $s['stop_number'], 'latitude' => $s['latitude'], 'longitude' => $s['longitude'], 'done' => $s['is_delivered'], 'collection' => $s['type'] === Delivery::TYPE_COLLECTION], $route['stops']),
            ],
            'directions_url' => $this->googleMapsUrl($route),
            'upcoming' => array_map(fn (array $d) => [
                'day' => self::shortDate($d['date']),
                'summary' => implode(' · ', array_filter([
                    $d['deliveries_count'] > 0 ? trans_choice(':count entrega|:count entregas', $d['deliveries_count']) : null,
                    $d['collections_count'] > 0 ? trans_choice(':count recolha|:count recolhas', $d['collections_count']) : null,
                ])),
            ], $plan['upcoming_days']),
        ]);
    }

    public function entrega(PainelEntregasRequest $request, int $delivery): Response
    {
        $order = $request->order();

        try {
            $d = $this->entregasStaff->detail($request->user(), $delivery, $order);
        } catch (ModelNotFoundException) {
            abort(404);
        } catch (AccessDeniedHttpException $e) {
            abort(403, $e->getMessage());
        }

        $leg = $d['leg'];
        $eta = $leg !== null ? now()->addMinutes($leg['duration_min'])->setTimezone(config('app.display_timezone'))->format('H:i') : null;

        $collection = $d['type'] === Delivery::TYPE_COLLECTION;

        return Inertia::render('Staff/EntregaEmCurso', ['delivery' => [
            'id' => $d['id'],
            'type' => $collection ? __('Recolha') : __('Entrega'),
            'order' => $order,
            'items_title' => $collection ? __('A recolher') : __('A entregar'),
            'number' => $d['order_reference'],
            'customer' => $d['client']['name'],
            'phone' => $d['client']['phone'] ?? '',
            'note' => $d['notes'] ? __('Nota: :note', ['note' => trim(str_replace('[demonstração]', '', $d['notes']))]) : '',
            'stop' => __(':type · paragem :n de :total · janela :window · :place', [
                'type' => $collection ? __('Recolha') : __('Entrega'),
                'n' => $d['stop_info']['current_stop'],
                'total' => $d['stop_info']['total_stops'],
                'window' => $this->window($d['scheduled_at'], '–'),
                'place' => trim($d['address'].', '.$d['city'], ', '),
            ]),
            'status' => $d['is_delivered'] ? ($collection ? __('Recolhida') : __('Entregue')) : __('Em rota'),
            'done' => $d['is_delivered'],
            'back' => $collection ? 'ops.recolhas' : 'ops.entregas',
            'complete_label' => $collection ? __('Marcar como recolhida') : __('Marcar como entregue'),
            'eta' => $leg !== null
                ? ['minutes' => "{$leg['duration_min']} min", 'detail' => __(':km · chegada às :time', ['km' => self::km($leg['distance_km']), 'time' => $eta])]
                : ['minutes' => '—', 'detail' => __('Rota indisponível neste momento')],
            'from' => $leg['from'] ?? null,
            'items' => array_map(fn (array $i) => ['name' => "{$i['name']} ×{$i['quantity']}", 'checked' => false], $d['items_to_deliver']),
            'directions' => array_map(fn (array $step, int $i) => [
                'icon' => $i === array_key_last($leg['steps']) ? 'flag' : (preg_match('/direita/i', $step['instruction']) ? 'right' : (preg_match('/esquerda/i', $step['instruction']) ? 'left' : 'up')),
                'text' => $step['instruction'],
                'distance' => $step['distance_m'] > 0 ? self::meters($step['distance_m']) : '',
            ], $leg['steps'] ?? [], array_keys($leg['steps'] ?? [])),
            'map' => $leg === null ? null : [
                'path' => $leg['path'],
                // parte do armazém (S) na 1.ª paragem; nas outras, da paragem anterior
                'from' => ['label' => $d['stop_info']['current_stop'] === 1 ? 'S' : (string) ($d['stop_info']['current_stop'] - 1), 'latitude' => $leg['path'][0][0] ?? $d['origin']['latitude'], 'longitude' => $leg['path'][0][1] ?? $d['origin']['longitude'], 'title' => $leg['from']],
                'to' => ['label' => (string) $d['stop_info']['current_stop'], 'latitude' => $d['latitude'], 'longitude' => $d['longitude'], 'title' => $d['address']],
            ],
            'directions_url' => sprintf('https://www.google.com/maps/dir/?api=1&destination=%s,%s&travelmode=driving', $d['latitude'], $d['longitude']),
        ]]);
    }

    private function knownId(string $list, int $id): bool
    {
        return in_array($id, array_column(LogisticaDemo::today()[$list], 'id'), true);
    }

    /**
     * Opções do seletor de dia: hoje, amanhã e os dias com entregas.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function dayOptions(Carbon $today, array $plan): array
    {
        $options = [
            $today->toDateString() => __('Hoje · :date', ['date' => self::shortDate($today->toDateString())]),
            $today->copy()->addDay()->toDateString() => __('Amanhã · :date', ['date' => self::shortDate($today->copy()->addDay()->toDateString())]),
        ];
        foreach ([$plan['date'], ...array_column($plan['upcoming_days'], 'date')] as $date) {
            $options[$date] ??= self::shortDate($date);
        }
        ksort($options);

        return array_map(fn ($value, $label) => ['value' => $value, 'label' => $label], array_keys($options), $options);
    }

    /** Percurso inteiro no Google Maps (abre a app de navegação no telemóvel). */
    private function googleMapsUrl(array $route): ?string
    {
        if ($route['stops'] === []) {
            return null;
        }

        $point = fn (array $p) => $p['latitude'].','.$p['longitude'];
        $origin = $point($route['origin']);

        return 'https://www.google.com/maps/dir/?'.http_build_query([
            'api' => 1,
            'origin' => $origin,
            'destination' => $origin,
            'waypoints' => implode('|', array_map($point, $route['stops'])),
            'travelmode' => 'driving',
        ]);
    }

    private function window(?string $scheduledAt, string $dash = ' – '): string
    {
        if ($scheduledAt === null) {
            return '—';
        }

        $start = Carbon::parse($scheduledAt)->setTimezone(config('app.display_timezone'));

        return $start->format('H:i').$dash.$start->copy()->addHours(self::WINDOW_HOURS)->format('H:i');
    }

    private static function km(float $km): string
    {
        return str_replace('.', ',', (string) $km).' km';
    }

    private static function meters(float $m): string
    {
        return $m >= 1000 ? str_replace('.', ',', (string) round($m / 1000, 1)).' km' : ((int) round($m)).' m';
    }

    private static function duration(int $minutes): string
    {
        return $minutes >= 60 ? sprintf('%dh%02d', intdiv($minutes, 60), $minutes % 60) : "{$minutes} min";
    }

    private static function shortDate(string $date): string
    {
        $months = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        $d = Carbon::parse($date);

        return sprintf('%02d %s', $d->day, $months[$d->month - 1]);
    }
}
