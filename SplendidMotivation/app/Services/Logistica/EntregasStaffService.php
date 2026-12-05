<?php

namespace App\Services\Logistica;

use App\Contracts\RouteProvider;
use App\Exceptions\Logistica\MapasUnavailableException;
use App\Models\Delivery;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Reservas\ReservaService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Painel de entregas do Staff (logisticaopenapi_2.yaml: GET /staff/entregas e /staff/entregas/{id}).
 *
 * A ordem das paragens é a do caminho mais curto: o OpenRouteService (VROOM) escolhe a ordem a partir
 * do armazém e o percurso de carro é calculado por essa ordem (armazém → paragens → armazém).
 * Se o serviço de mapas falhar, as paragens ficam pela hora marcada e sem mapa.
 *
 * RGPD: cada colaborador só vê as entregas atribuídas a ele (`deliveries.staff_id`).
 */
class EntregasStaffService
{
    public function __construct(
        private readonly RouteProvider $routes,
        private readonly ReservaService $reservas,
    ) {}

    /** "Hoje" no fuso de quem usa o site (as datas na base de dados estão em UTC). */
    public static function today(): Carbon
    {
        return now(config('app.display_timezone'))->startOfDay();
    }

    /**
     * @return array<string, mixed>
     */
    public function dayPlan(User $staff, Carbon $day, bool $refresh = false): array
    {
        $tz = (string) config('app.display_timezone');
        $day = $day->copy()->setTimezone($tz)->startOfDay();
        $deliveries = $this->deliveriesOn($staff, $day);

        $plan = $this->routePlan($deliveries, $refresh);
        $byId = $deliveries->keyBy('id');
        $reservations = $this->reservationsFor($deliveries);

        $stops = [];
        foreach ($plan['order'] as $i => $deliveryId) {
            /** @var Delivery $delivery */
            $delivery = $byId[$deliveryId];
            $reservation = $reservations[$delivery->reservations_id] ?? null;
            $leg = $plan['legs'][$i] ?? null;

            $stops[] = [
                'stop_number' => $i + 1,
                'delivery_id' => $delivery->id,
                'reservations_id' => $delivery->reservations_id,
                'reference' => ReservaService::reference($delivery->reservations_id),
                'is_delivered' => (bool) $delivery->is_delivered,
                'scheduled_at' => $delivery->scheduled_at?->toIso8601String(),
                'completed_at' => $delivery->completed_at?->toIso8601String(),
                'client_name' => $reservation?->user?->name ?? __('Cliente'),
                'address' => $delivery->address,
                'postal_code' => $delivery->postal_code,
                'city' => $delivery->city,
                'latitude' => (float) $delivery->latitude,
                'longitude' => (float) $delivery->longitude,
                'equipment_summary' => $this->equipmentSummary($reservation),
                'leg_distance_km' => $leg ? round($leg['distance_m'] / 1000, 1) : null,
                'leg_duration_min' => $leg ? (int) max(1, round($leg['duration_s'] / 60)) : null,
            ];
        }

        $next7 = Delivery::query()
            ->where('staff_id', $staff->id)
            ->whereBetween('scheduled_at', [$day->copy()->addDay()->utc(), $day->copy()->addDays(8)->utc()])
            ->get(['scheduled_at']);

        return [
            'date' => $day->toDateString(),
            'kpis' => [
                'deliveries_today' => $deliveries->count(),
                'deliveries_completed_today' => $deliveries->where('is_delivered', true)->count(),
                'next_7_days_total' => $next7->count(),
            ],
            'route' => [
                'optimized' => $plan['optimized'],
                'total_stops' => count($stops),
                'distance_km' => $plan['distance_m'] !== null ? round($plan['distance_m'] / 1000, 1) : null,
                'duration_min' => $plan['duration_s'] !== null ? (int) round($plan['duration_s'] / 60) : null,
                'origin' => $this->origin(),
                'path' => $plan['path'],
                'stops' => $stops,
            ],
            'upcoming_days' => $next7
                ->groupBy(fn (Delivery $d) => $d->scheduled_at->copy()->setTimezone($tz)->toDateString())
                ->map(fn (Collection $group, string $date) => ['date' => $date, 'deliveries_count' => $group->count()])
                ->sortKeys()
                ->values()
                ->take(3)
                ->all(),
        ];
    }

    /**
     * Uma entrega do colaborador, com a paragem em que está e o caminho desde a paragem anterior
     * (ou desde o armazém, se for a primeira).
     *
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException entrega inexistente (404)
     * @throws AccessDeniedHttpException entrega de outro colaborador (403)
     */
    public function detail(User $staff, int $deliveryId): array
    {
        $delivery = Delivery::query()->findOrFail($deliveryId);

        if ((int) $delivery->staff_id !== (int) $staff->id) {
            throw new AccessDeniedHttpException(__('Esta entrega está atribuída a outro colaborador.'));
        }

        $plan = $this->dayPlan($staff, $delivery->scheduled_at->copy()->setTimezone(config('app.display_timezone')));
        $stops = collect($plan['route']['stops']);
        $stop = $stops->firstWhere('delivery_id', $delivery->id);
        $previous = $stops->firstWhere('stop_number', $stop['stop_number'] - 1);
        $from = $previous ? [$previous['latitude'], $previous['longitude']] : [$plan['route']['origin']['latitude'], $plan['route']['origin']['longitude']];

        $leg = null;
        try {
            $route = $this->cached('leg', [$from, [$stop['latitude'], $stop['longitude']]], fn () => $this->routes->route(
                $from,
                [$stop['latitude'], $stop['longitude']],
            ));
            $leg = [
                'from' => $previous ? $previous['address'] : $plan['route']['origin']['name'],
                'distance_km' => round($route['distance_m'] / 1000, 1),
                'duration_min' => (int) max(1, round($route['duration_s'] / 60)),
                'path' => $route['geometry'],
                'steps' => $route['steps'],
            ];
        } catch (MapasUnavailableException $e) {
            Log::warning('Rota da entrega indisponível.', ['delivery_id' => $delivery->id, 'erro' => $e->getMessage()]);
        }

        $reservation = $this->reservas->find($delivery->reservations_id);

        return [
            'id' => $delivery->id,
            'reservations_id' => $delivery->reservations_id,
            'staff_id' => $delivery->staff_id,
            'is_delivered' => (bool) $delivery->is_delivered,
            'address' => $delivery->address,
            'postal_code' => $delivery->postal_code,
            'city' => $delivery->city,
            'latitude' => (float) $delivery->latitude,
            'longitude' => (float) $delivery->longitude,
            'scheduled_at' => $delivery->scheduled_at?->toIso8601String(),
            'completed_at' => $delivery->completed_at?->toIso8601String(),
            'notes' => $delivery->notes,
            'order_reference' => ReservaService::reference($delivery->reservations_id),
            'stop_info' => ['current_stop' => $stop['stop_number'], 'total_stops' => $plan['route']['total_stops']],
            'client' => [
                'name' => $reservation?->user?->name ?? __('Cliente'),
                'phone' => $reservation?->user?->phone,
            ],
            'items_to_deliver' => ($reservation?->items ?? collect())->map(fn ($item) => [
                'equipment_id' => $item->equipment_id,
                'name' => (string) ($item->getAttribute('equipment_name') ?? __('Equipamento')),
                'quantity' => (int) $item->quantity,
            ])->values()->all(),
            'origin' => $plan['route']['origin'],
            'leg' => $leg,
        ];
    }

    /**
     * @return Collection<int, Delivery>
     */
    private function deliveriesOn(User $staff, Carbon $day): Collection
    {
        return Delivery::query()
            ->where('staff_id', $staff->id)
            ->whereBetween('scheduled_at', [$day->copy()->utc(), $day->copy()->endOfDay()->utc()])
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Ordem do caminho mais curto e percurso por essa ordem. Fica em cache enquanto as paragens não mudarem.
     *
     * @param  Collection<int, Delivery>  $deliveries
     * @return array{optimized: bool, order: array<int, int>, legs: array<int, array{distance_m: float, duration_s: float}>, distance_m: float|null, duration_s: float|null, path: array<int, array{0: float, 1: float}>|null}
     */
    private function routePlan(Collection $deliveries, bool $refresh): array
    {
        $byTime = $deliveries->pluck('id')->all();

        if ($deliveries->isEmpty()) {
            return ['optimized' => false, 'order' => [], 'legs' => [], 'distance_m' => null, 'duration_s' => null, 'path' => null];
        }

        $origin = $this->origin();
        $start = [$origin['latitude'], $origin['longitude']];
        $points = $deliveries->mapWithKeys(fn (Delivery $d) => [$d->id => [(float) $d->latitude, (float) $d->longitude]])->all();

        try {
            return $this->cached('plano', [$start, $points], function () use ($start, $points) {
                $order = count($points) > 1
                    ? $this->routes->optimize($start, $points)['order']
                    : array_keys($points);

                $route = $this->routes->routeVia([$start, ...array_map(fn ($id) => $points[$id], $order), $start]);

                return [
                    'optimized' => count($points) > 1,
                    'order' => array_map('intval', $order),
                    // troços: armazém → 1, 1 → 2, …; o último (regresso ao armazém) não é de nenhuma paragem
                    'legs' => array_slice(array_map(fn ($leg) => ['distance_m' => $leg['distance_m'], 'duration_s' => $leg['duration_s']], $route['legs']), 0, count($order)),
                    'distance_m' => $route['distance_m'],
                    'duration_s' => $route['duration_s'],
                    'path' => $route['geometry'],
                ];
            }, $refresh);
        } catch (MapasUnavailableException $e) {
            Log::warning('Rota do dia indisponível: paragens pela hora marcada.', ['erro' => $e->getMessage()]);

            return ['optimized' => false, 'order' => $byTime, 'legs' => [], 'distance_m' => null, 'duration_s' => null, 'path' => null];
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $compute
     * @return T
     */
    private function cached(string $kind, array $input, callable $compute, bool $refresh = false): mixed
    {
        $key = "mapas:{$kind}:".md5(json_encode($input));

        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addMinutes((int) config('mapas.cache_minutes')), $compute);
    }

    /**
     * @param  Collection<int, Delivery>  $deliveries
     * @return array<int, Reservation>
     */
    private function reservationsFor(Collection $deliveries): array
    {
        $result = [];
        foreach ($deliveries->pluck('reservations_id')->unique() as $id) {
            $result[$id] = $this->reservas->find((int) $id);
        }

        return $result;
    }

    private function equipmentSummary(?Reservation $reservation): string
    {
        if ($reservation === null) {
            return '';
        }

        return $reservation->items
            ->map(fn ($item) => ($item->getAttribute('equipment_name') ?? __('Equipamento')).($item->quantity > 1 ? " ×{$item->quantity}" : ''))
            ->implode(' · ');
    }

    /**
     * @return array{name: string, latitude: float, longitude: float}
     */
    private function origin(): array
    {
        $origin = config('mapas.armazem');

        return ['name' => (string) $origin['nome'], 'latitude' => (float) $origin['latitude'], 'longitude' => (float) $origin['longitude']];
    }
}
