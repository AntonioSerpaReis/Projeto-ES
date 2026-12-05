<?php

namespace App\Http\Controllers\Web\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\PainelEntregasRequest;
use App\Services\Logistica\EntregasStaffService;
use App\Support\DemoData\LogisticaDemo;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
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

    public function entregas(PainelEntregasRequest $request): Response
    {
        $plan = $this->entregasStaff->dayPlan($request->user(), $request->day(), $request->boolean('refresh'));
        $route = $plan['route'];
        $today = EntregasStaffService::today();
        $firstPending = collect($route['stops'])->firstWhere('is_delivered', false)['delivery_id'] ?? null;

        return Inertia::render('Staff/Entregas', [
            'date' => $plan['date'],
            'days' => $this->dayOptions($today, $plan),
            'stats' => [
                ['label' => __('Entregas hoje'), 'value' => (string) $plan['kpis']['deliveries_today'], 'hint' => trans_choice(':count paragem|:count paragens', $route['total_stops'])],
                ['label' => __('Entregues'), 'value' => (string) $plan['kpis']['deliveries_completed_today'], 'hint' => __('de :total', ['total' => $plan['kpis']['deliveries_today']])],
                ['label' => __('Próximos 7 dias'), 'value' => (string) $plan['kpis']['next_7_days_total'], 'hint' => __('entregas agendadas')],
                ['label' => __('Distância hoje'), 'value' => $route['distance_km'] !== null ? self::km($route['distance_km']) : '—', 'hint' => $route['duration_min'] !== null ? __('~:time de condução', ['time' => self::duration($route['duration_min'])]) : __('rota indisponível')],
            ],
            'stops' => array_map(fn (array $s) => [
                'id' => $s['delivery_id'],
                'order' => $s['stop_number'],
                'window' => $this->window($s['scheduled_at']),
                'type' => __('Entrega'),
                'status' => $s['is_delivered'] ? __('Entregue') : ($s['delivery_id'] === $firstPending ? __('Em rota') : __('Agendada')),
                'number' => $s['reference'],
                'customer' => $s['client_name'],
                'place' => trim($s['address'].', '.$s['city'], ', '),
                'equipment' => $s['equipment_summary'],
                'leg' => $s['leg_distance_km'] !== null ? __(':km · ~:min min desde a paragem anterior', ['km' => self::km($s['leg_distance_km']), 'min' => $s['leg_duration_min']]) : null,
            ], $route['stops']),
            'route' => $route['total_stops'] === 0
                ? __('Sem entregas neste dia.')
                : ($route['distance_km'] !== null
                    ? __(':stops · :km · ~:time de condução · caminho mais curto calculado pelo OpenRouteService', [
                        'stops' => trans_choice(':count paragem|:count paragens', $route['total_stops']),
                        'km' => self::km($route['distance_km']),
                        'time' => self::duration($route['duration_min']),
                    ])
                    : __('Rota indisponível neste momento: paragens pela hora marcada.')),
            'map' => $route['path'] === null ? null : [
                'origin' => $route['origin'],
                'path' => $route['path'],
                'stops' => array_map(fn (array $s) => ['label' => (string) $s['stop_number'], 'latitude' => $s['latitude'], 'longitude' => $s['longitude'], 'done' => $s['is_delivered']], $route['stops']),
            ],
            'directions_url' => $this->googleMapsUrl($route),
            'upcoming' => array_map(fn (array $d) => [
                'day' => self::shortDate($d['date']),
                'summary' => trans_choice(':count entrega|:count entregas', $d['deliveries_count']),
            ], $plan['upcoming_days']),
        ]);
    }

    public function entrega(Request $request, int $delivery): Response
    {
        try {
            $d = $this->entregasStaff->detail($request->user(), $delivery);
        } catch (ModelNotFoundException) {
            abort(404);
        } catch (AccessDeniedHttpException $e) {
            abort(403, $e->getMessage());
        }

        $leg = $d['leg'];
        $eta = $leg !== null ? now()->addMinutes($leg['duration_min'])->setTimezone(config('app.display_timezone'))->format('H:i') : null;

        return Inertia::render('Staff/EntregaEmCurso', ['delivery' => [
            'id' => $d['id'],
            'number' => $d['order_reference'],
            'customer' => $d['client']['name'],
            'phone' => $d['client']['phone'] ?? '',
            'note' => $d['notes'] ? __('Nota: :note', ['note' => trim(str_replace('[demonstração]', '', $d['notes']))]) : '',
            'stop' => __('Paragem :n de :total · janela :window · :place', [
                'n' => $d['stop_info']['current_stop'],
                'total' => $d['stop_info']['total_stops'],
                'window' => $this->window($d['scheduled_at'], '–'),
                'place' => trim($d['address'].', '.$d['city'], ', '),
            ]),
            'status' => $d['is_delivered'] ? __('Entregue') : __('Em rota'),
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
