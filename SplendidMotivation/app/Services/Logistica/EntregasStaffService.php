<?php

namespace App\Services\Logistica;

use App\Contracts\RouteProvider;
use App\Events\Logistica\DeliveryCompleted;
use App\Events\Logistica\DeliveryProblemReported;
use App\Events\Logistica\DeliveryStarted;
use App\Exceptions\Logistica\MapasUnavailableException;
use App\Models\Delivery;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Reservas\ReservaService;
use App\Services\Utilizadores\ProfileService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Painel de entregas e recolhas do Staff (logisticaopenapi_2.yaml: GET /staff/entregas e /staff/entregas/{id}).
 *
 * Três ordens para as paragens do dia, sempre com partida e chegada no armazém:
 * - `hora`: pela hora marcada com o cliente (por omissão);
 * - `otimizada`: o caminho mais curto que ainda chega a cada paragem dentro da sua janela (VROOM com janelas);
 * - `distancia`: o caminho mais curto, ignorando as horas.
 * Para cada paragem prevê-se a chegada (troços do OpenRouteService + tempo parado) e avisa-se se fica fora
 * da janela. Se o serviço de mapas falhar, as paragens ficam pela hora marcada e sem mapa.
 *
 * RGPD: cada colaborador só vê as paragens atribuídas a ele (`deliveries.staff_id`). O Admin, em supervisão,
 * escolhe um colaborador e vê o painel dele tal como ele o vê, mas só para consulta: iniciar, concluir e
 * reportar problemas fica para o colaborador atribuído.
 *
 * Só contam paragens de reservas pagas (`confirmed`) ou em curso (`in_progress`): a entrega é criada no
 * checkout, antes do pagamento, e uma reserva por pagar ou cancelada nunca sai do armazém.
 */
class EntregasStaffService
{
    public const ORDER_TIME = 'hora';

    public const ORDER_OPTIMIZED = 'otimizada';

    public const ORDER_DISTANCE = 'distancia';

    public const ORDERS = [self::ORDER_TIME, self::ORDER_OPTIMIZED, self::ORDER_DISTANCE];

    /** Estados da reserva cujas paragens o Staff faz. */
    private const ACTIVE_RESERVATION = ['confirmed', 'in_progress'];

    public function __construct(
        private readonly RouteProvider $routes,
        private readonly ReservaService $reservas,
        private readonly ProfileService $profiles,
    ) {}

    /** O Admin só consulta as paragens; quem as faz é o Staff. */
    public static function isReadOnly(User $user): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Colaboradores que o Admin pode escolher (vazio para o Staff, que só vê as suas paragens).
     *
     * @return list<array{id: int, name: string}>
     */
    public function collaborators(User $viewer): array
    {
        return self::isReadOnly($viewer) ? $this->profiles->staffMembers() : [];
    }

    /**
     * De quem é o painel a mostrar. O Staff vê sempre o seu; o Admin vê o do colaborador pedido ou, por
     * omissão, o do primeiro (por nome) que tem paragens nesse dia. Null se não houver colaboradores.
     *
     * @return array{id: int, name: string}|null
     *
     * @throws AccessDeniedHttpException o Staff pediu o painel de outro colaborador (403)
     * @throws ModelNotFoundException o colaborador pedido não existe ou não é do Staff (404)
     */
    public function collaboratorFor(User $viewer, ?int $requested, Carbon $day): ?array
    {
        if (! self::isReadOnly($viewer)) {
            if ($requested !== null && $requested !== (int) $viewer->id) {
                throw new AccessDeniedHttpException(__('Só podes ver as paragens atribuídas a ti.'));
            }

            return ['id' => (int) $viewer->id, 'name' => (string) $viewer->name];
        }

        $staff = collect($this->profiles->staffMembers());

        if ($requested !== null) {
            return $staff->firstWhere('id', $requested)
                ?? throw (new ModelNotFoundException)->setModel(User::class, [$requested]);
        }

        if ($staff->isEmpty()) {
            return null;
        }

        $day = $day->copy()->setTimezone((string) config('app.display_timezone'))->startOfDay();
        $busy = $this->onlyActive(Delivery::query()
            ->whereIn('staff_id', $staff->pluck('id')->all())
            ->whereBetween('scheduled_at', [$day->copy()->utc(), $day->copy()->endOfDay()->utc()])
            ->get(['id', 'staff_id', 'reservations_id']))
            ->pluck('staff_id')
            ->map(fn ($id) => (int) $id)
            ->unique();

        return $staff->first(fn (array $s) => $busy->contains($s['id'])) ?? $staff->first();
    }

    /** "Hoje" no fuso de quem usa o site (as datas na base de dados estão em UTC). */
    public static function today(): Carbon
    {
        return now(config('app.display_timezone'))->startOfDay();
    }

    /**
     * Painel do dia de um colaborador (o próprio, ou o escolhido pelo Admin em `collaboratorFor`).
     *
     * @param  int|null  $staffId  colaborador; null = nenhum (painel vazio)
     * @param  string|null  $type  só entregas (`delivery`), só recolhas (`collection`) ou todas (null)
     * @return array<string, mixed>
     */
    public function dayPlan(?int $staffId, Carbon $day, string $order = self::ORDER_TIME, bool $refresh = false, ?string $type = null): array
    {
        $order = in_array($order, self::ORDERS, true) ? $order : self::ORDER_TIME;
        $tz = (string) config('app.display_timezone');
        $day = $day->copy()->setTimezone($tz)->startOfDay();
        $all = $this->stopsOn($staffId, $day);
        $stops = $type === null ? $all : $all->where('type', $type)->values();

        $plan = $this->routePlan($stops, $order, $refresh);
        $byId = $stops->keyBy('id');
        $reservations = $this->reservationsFor($stops);

        $rows = [];
        foreach ($plan['order'] as $i => $deliveryId) {
            /** @var Delivery $delivery */
            $delivery = $byId[$deliveryId];
            $reservation = $reservations[$delivery->reservations_id] ?? null;
            $leg = $plan['legs'][$i] ?? null;
            $arrival = $plan['arrivals'][$deliveryId] ?? null;

            $rows[] = [
                'stop_number' => $i + 1,
                'delivery_id' => $delivery->id,
                'type' => $delivery->type,
                'reservations_id' => $delivery->reservations_id,
                'reference' => ReservaService::reference($delivery->reservations_id),
                'is_delivered' => (bool) $delivery->is_delivered,
                'started_at' => $delivery->started_at?->toIso8601String(),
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
                'estimated_arrival' => $arrival?->toIso8601String(),
                'on_time' => $arrival === null ? null : $arrival->lte($this->windowEnd($delivery)),
            ];
        }

        $next7 = $staffId === null ? collect() : $this->onlyActive(Delivery::query()
            ->where('staff_id', $staffId)
            ->when($type, fn ($q) => $q->where('type', $type))
            ->whereBetween('scheduled_at', [$day->copy()->addDay()->utc(), $day->copy()->addDays(8)->utc()])
            ->get(['scheduled_at', 'type', 'reservations_id']));

        return [
            'date' => $day->toDateString(),
            'staff_id' => $staffId,
            'type' => $type,
            'kpis' => [
                // contagens do dia inteiro (entregas e recolhas), mesmo com o filtro
                'deliveries_today' => $all->where('type', Delivery::TYPE_DELIVERY)->count(),
                'collections_today' => $all->where('type', Delivery::TYPE_COLLECTION)->count(),
                'deliveries_completed_today' => $stops->where('is_delivered', true)->count(),
                'next_7_days_total' => $next7->count(),
            ],
            'route' => [
                'order' => $order,
                'optimized' => $plan['optimized'],
                'total_stops' => count($rows),
                'late_stops' => count(array_filter($rows, fn (array $r) => $r['on_time'] === false)),
                'distance_km' => $plan['distance_m'] !== null ? round($plan['distance_m'] / 1000, 1) : null,
                'duration_min' => $plan['duration_s'] !== null ? (int) round($plan['duration_s'] / 60) : null,
                'origin' => $this->origin(),
                'path' => $plan['path'],
                'stops' => $rows,
            ],
            'upcoming_days' => $next7
                ->groupBy(fn (Delivery $d) => $d->scheduled_at->copy()->setTimezone($tz)->toDateString())
                ->map(fn (Collection $group, string $date) => [
                    'date' => $date,
                    'deliveries_count' => $group->where('type', Delivery::TYPE_DELIVERY)->count(),
                    'collections_count' => $group->where('type', Delivery::TYPE_COLLECTION)->count(),
                ])
                ->sortKeys()
                ->values()
                ->take(3)
                ->all(),
        ];
    }

    /**
     * Uma paragem do colaborador, com o lugar dela na ordem escolhida e o caminho desde a paragem
     * anterior (ou desde o armazém, se for a primeira).
     *
     * @return array<string, mixed>
     *
     * O Admin vê qualquer paragem atribuída (só para consulta), com a ordem do colaborador dela.
     *
     * @throws ModelNotFoundException paragem inexistente ou sem colaborador (404)
     * @throws AccessDeniedHttpException paragem de outro colaborador (403)
     */
    public function detail(User $viewer, int $deliveryId, string $order = self::ORDER_TIME): array
    {
        $delivery = Delivery::query()->findOrFail($deliveryId);

        if (! self::isReadOnly($viewer)) {
            $this->assertAssigned($viewer, $delivery);
        }

        // Paragem de uma reserva por pagar ou cancelada, ou ainda sem colaborador: não existe para o Staff.
        if ($delivery->staff_id === null || $this->onlyActive(collect([$delivery]))->isEmpty()) {
            throw (new ModelNotFoundException)->setModel(Delivery::class, [$deliveryId]);
        }

        // a paragem anterior é a da mesma aba (entregas com entregas, recolhas com recolhas)
        $plan = $this->dayPlan((int) $delivery->staff_id, $delivery->scheduled_at->copy()->setTimezone(config('app.display_timezone')), $order, false, $delivery->type);
        $stops = collect($plan['route']['stops']);
        $stop = $stops->firstWhere('delivery_id', $delivery->id);
        $previous = $stops->firstWhere('stop_number', $stop['stop_number'] - 1);
        $from = $previous ? [$previous['latitude'], $previous['longitude']] : [$plan['route']['origin']['latitude'], $plan['route']['origin']['longitude']];

        $leg = null;
        try {
            $route = $this->cached('troco', [$from, [$stop['latitude'], $stop['longitude']]], fn () => $this->routes->route(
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
            Log::warning('Rota da paragem indisponível.', ['delivery_id' => $delivery->id, 'erro' => $e->getMessage()]);
        }

        $reservation = $this->reservas->find($delivery->reservations_id);

        return [
            'id' => $delivery->id,
            'type' => $delivery->type,
            'reservations_id' => $delivery->reservations_id,
            'staff_id' => $delivery->staff_id,
            'is_delivered' => (bool) $delivery->is_delivered,
            'started_at' => $delivery->started_at?->toIso8601String(),
            'address' => $delivery->address,
            'postal_code' => $delivery->postal_code,
            'city' => $delivery->city,
            'latitude' => (float) $delivery->latitude,
            'longitude' => (float) $delivery->longitude,
            'scheduled_at' => $delivery->scheduled_at?->toIso8601String(),
            'completed_at' => $delivery->completed_at?->toIso8601String(),
            'notes' => $delivery->notes,
            'order_reference' => ReservaService::reference($delivery->reservations_id),
            'stop_info' => [
                'current_stop' => $stop['stop_number'],
                'total_stops' => $plan['route']['total_stops'],
                'order' => $plan['route']['order'],
                'estimated_arrival' => $stop['estimated_arrival'],
                'on_time' => $stop['on_time'],
            ],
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
     * Marca a paragem como feita (`concluido` no contrato). Numa entrega o equipamento fica com o cliente:
     * cria o aluguer (`rentals`) e a reserva passa a `in_progress`. Numa recolha o equipamento volta ao
     * armazém e a reserva fica "por conferir" na aba Devoluções até se registar a devolução.
     *
     * @throws ModelNotFoundException paragem inexistente (404)
     * @throws AccessDeniedHttpException paragem de outro colaborador (403)
     * @throws ValidationException já estava concluída (422)
     */
    /**
     * O colaborador sai para a paragem: guarda `started_at` ("Em rota") e publica `delivery.started`, que
     * avisa o resto da equipa. Mesmas regras de estado da reserva que concluir.
     *
     * @throws AccessDeniedHttpException|ModelNotFoundException|ValidationException
     */
    public function start(User $staff, int $deliveryId): Delivery
    {
        return DB::transaction(function () use ($staff, $deliveryId) {
            /** @var Delivery $delivery */
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($deliveryId);
            $this->assertAssigned($staff, $delivery);
            $collection = $delivery->type === Delivery::TYPE_COLLECTION;

            if ($delivery->is_delivered) {
                throw ValidationException::withMessages(['delivery' => $collection ? __('Esta recolha já está concluída.') : __('Esta entrega já está concluída.')]);
            }
            if ($delivery->started_at !== null) {
                throw ValidationException::withMessages(['delivery' => $collection ? __('Esta recolha já foi iniciada.') : __('Esta entrega já foi iniciada.')]);
            }
            $this->assertReservationAllows($delivery);

            $delivery->started_at = now();
            $delivery->save();

            DeliveryStarted::dispatch($delivery);

            return $delivery;
        });
    }

    public function complete(User $staff, int $deliveryId): Delivery
    {
        return DB::transaction(function () use ($staff, $deliveryId) {
            /** @var Delivery $delivery */
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($deliveryId);
            $this->assertAssigned($staff, $delivery);

            if ($delivery->is_delivered) {
                throw ValidationException::withMessages(['delivery' => $delivery->type === Delivery::TYPE_COLLECTION
                    ? __('Esta recolha já está concluída.')
                    : __('Esta entrega já está concluída.')]);
            }

            $this->assertReservationAllows($delivery);

            $delivery->is_delivered = true;
            $delivery->completed_at = now();
            $delivery->save();

            if ($delivery->type === Delivery::TYPE_DELIVERY) {
                Rental::query()->firstOrCreate(
                    ['reservation_id' => $delivery->reservations_id],
                    ['staff_id' => $staff->id, 'picked_up_at' => now(), 'status' => 'active'],
                );
                $this->reservas->markInProgress($delivery->reservations_id);
            }

            DeliveryCompleted::dispatch($delivery);

            return $delivery;
        });
    }

    /**
     * Regista um problema na paragem (`problema` no contrato): fica nas notas, com data, hora e autor,
     * e é publicado `delivery.problem` para o administrador.
     *
     * @throws ModelNotFoundException
     * @throws AccessDeniedHttpException
     */
    public function reportProblem(User $staff, int $deliveryId, string $issue): Delivery
    {
        $delivery = Delivery::query()->findOrFail($deliveryId);
        $this->assertAssigned($staff, $delivery);

        $stamp = now(config('app.display_timezone'))->format('d/m/Y H:i');
        $line = "[Problema {$stamp} · {$staff->name}] ".trim($issue);
        $delivery->notes = trim(($delivery->notes ? $delivery->notes."\n" : '').$line);
        $delivery->save();

        DeliveryProblemReported::dispatch($delivery, trim($issue));

        return $delivery;
    }

    /** Só o colaborador atribuído mexe na paragem; o Admin só consulta. */
    private function assertAssigned(User $staff, Delivery $delivery): void
    {
        if (self::isReadOnly($staff)) {
            throw new AccessDeniedHttpException(__('O Admin só pode consultar as entregas e recolhas: quem as inicia e conclui é o colaborador atribuído.'));
        }
        if ((int) $delivery->staff_id !== (int) $staff->id) {
            throw new AccessDeniedHttpException(__('Esta paragem está atribuída a outro colaborador.'));
        }
    }

    /**
     * Entrega só de reservas pagas; recolha só depois de o equipamento estar com o cliente.
     *
     * @throws ValidationException
     */
    private function assertReservationAllows(Delivery $delivery): void
    {
        $status = $this->reservas->statusesByIds([(int) $delivery->reservations_id])[$delivery->reservations_id] ?? null;
        $allowed = $delivery->type === Delivery::TYPE_COLLECTION ? ['in_progress'] : ['confirmed', 'in_progress'];

        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['delivery' => match (true) {
                in_array($status, ['pending', 'cancelled', null], true) => __('Esta reserva não está paga ou foi cancelada: o equipamento não sai do armazém.'),
                default => __('O equipamento ainda não foi entregue: conclua primeiro a entrega.'),
            }]);
        }
    }

    /**
     * Entregas e recolhas do dia (no fuso de apresentação), pela hora marcada.
     *
     * @return Collection<int, Delivery>
     */
    private function stopsOn(?int $staffId, Carbon $day): Collection
    {
        if ($staffId === null) {
            return collect();
        }

        return $this->onlyActive(Delivery::query()
            ->where('staff_id', $staffId)
            ->whereBetween('scheduled_at', [$day->copy()->utc(), $day->copy()->endOfDay()->utc()])
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get());
    }

    /**
     * Só as paragens de reservas pagas ou em curso (o estado pede-se à Reservas API).
     *
     * @param  Collection<int, Delivery>  $deliveries
     * @return Collection<int, Delivery>
     */
    private function onlyActive(Collection $deliveries): Collection
    {
        $statuses = $this->reservas->statusesByIds($deliveries->pluck('reservations_id')->map(fn ($id) => (int) $id)->all());

        return $deliveries
            ->filter(fn (Delivery $d) => in_array($statuses[$d->reservations_id] ?? null, self::ACTIVE_RESERVATION, true))
            ->values();
    }

    /**
     * Ordem pedida, percurso por essa ordem e chegadas previstas. Fica em cache enquanto as paragens não mudarem.
     *
     * @param  Collection<int, Delivery>  $stops
     * @return array{optimized: bool, order: array<int, int>, legs: array<int, array{distance_m: float, duration_s: float}>, arrivals: array<int, Carbon>, distance_m: float|null, duration_s: float|null, path: array<int, array{0: float, 1: float}>|null}
     */
    private function routePlan(Collection $stops, string $order, bool $refresh): array
    {
        $byTime = $stops->pluck('id')->map(fn ($id) => (int) $id)->all();
        $none = ['optimized' => false, 'order' => $byTime, 'legs' => [], 'arrivals' => [], 'distance_m' => null, 'duration_s' => null, 'path' => null];

        if ($stops->isEmpty()) {
            return $none;
        }

        $origin = $this->origin();
        $start = [$origin['latitude'], $origin['longitude']];
        $points = $stops->mapWithKeys(fn (Delivery $d) => [$d->id => [(float) $d->latitude, (float) $d->longitude]])->all();
        $windows = $stops->mapWithKeys(fn (Delivery $d) => [$d->id => [$d->scheduled_at->getTimestamp(), $this->windowEnd($d)->getTimestamp()]])->all();
        $service = (int) config('mapas.paragem_minutos') * 60;

        try {
            $plan = $this->cached("plano:{$order}", [$start, $points, $windows, $service], function () use ($order, $start, $points, $windows, $service, $byTime) {
                $sequence = match (true) {
                    $order === self::ORDER_TIME || count($points) === 1 => $byTime,
                    $order === self::ORDER_OPTIMIZED => $this->withUnassignedAtTheEnd($this->routes->optimize($start, $points, $windows, $service), $byTime),
                    default => $this->routes->optimize($start, $points)['order'],
                };
                $sequence = array_map('intval', $sequence);

                $route = $this->routes->routeVia([$start, ...array_map(fn ($id) => $points[$id], $sequence), $start]);

                return [
                    'optimized' => $order !== self::ORDER_TIME && count($points) > 1,
                    'order' => $sequence,
                    // troços: armazém → 1, 1 → 2, …; o último (regresso ao armazém) não é de nenhuma paragem
                    'legs' => array_slice(array_map(fn ($leg) => ['distance_m' => $leg['distance_m'], 'duration_s' => $leg['duration_s']], $route['legs']), 0, count($sequence)),
                    'distance_m' => $route['distance_m'],
                    'duration_s' => $route['duration_s'],
                    'path' => $route['geometry'],
                ];
            }, $refresh);
        } catch (MapasUnavailableException $e) {
            Log::warning('Rota do dia indisponível: paragens pela hora marcada.', ['erro' => $e->getMessage()]);

            return $none;
        }

        $plan['arrivals'] = $this->estimateArrivals($plan['order'], $plan['legs'], $stops->keyBy('id'), $service);

        return $plan;
    }

    /**
     * Chegada prevista a cada paragem: sai do armazém a tempo de chegar à 1.ª no início da janela; se
     * chegar antes do início de uma janela, espera; em cada paragem fica parado `$service` segundos.
     *
     * @param  array<int, int>  $sequence
     * @param  array<int, array{distance_m: float, duration_s: float}>  $legs
     * @param  Collection<int, Delivery>  $byId
     * @return array<int, Carbon>
     */
    private function estimateArrivals(array $sequence, array $legs, Collection $byId, int $service): array
    {
        if ($sequence === [] || count($legs) < count($sequence)) {
            return [];
        }

        $tz = (string) config('app.display_timezone');
        $first = $byId[$sequence[0]];
        $clock = $first->scheduled_at->copy()->subSeconds((int) $legs[0]['duration_s']);
        $arrivals = [];

        foreach ($sequence as $i => $id) {
            $clock = $clock->copy()->addSeconds((int) round($legs[$i]['duration_s']));
            $opens = $byId[$id]->scheduled_at;
            if ($clock->lt($opens)) {
                $clock = $opens->copy();
            }
            $arrivals[$id] = $clock->copy()->setTimezone($tz);
            $clock = $clock->copy()->addSeconds($service);
        }

        return $arrivals;
    }

    /**
     * Paragens que não cabem em nenhuma ordem que cumpra as janelas: vão no fim, pela hora marcada.
     *
     * @param  array{order: array<int, int|string>, unassigned: array<int, int|string>}  $result
     * @param  array<int, int>  $byTime
     * @return array<int, int|string>
     */
    private function withUnassignedAtTheEnd(array $result, array $byTime): array
    {
        $unassigned = array_values(array_filter($byTime, fn ($id) => in_array($id, $result['unassigned'] ?? [], false)));

        return [...$result['order'], ...$unassigned];
    }

    private function windowEnd(Delivery $delivery): Carbon
    {
        return $delivery->scheduled_at->copy()->addHours((int) config('mapas.janela_horas'));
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
     * @param  Collection<int, Delivery>  $stops
     * @return array<int, Reservation|null>
     */
    private function reservationsFor(Collection $stops): array
    {
        $result = [];
        foreach ($stops->pluck('reservations_id')->unique() as $id) {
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
