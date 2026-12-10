<?php

namespace App\Http\Controllers\Web\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\MovimentosRequest;
use App\Http\Requests\Logistica\PainelEntregasRequest;
use App\Models\Delivery;
use App\Models\Reservation;
use App\Services\Logistica\DevolucaoService;
use App\Services\Logistica\EntregasStaffService;
use App\Services\Logistica\LevantamentoService;
use App\Services\Logistica\MovimentosService;
use App\Services\Reservas\ReservaService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Área do Staff (/ops): levantamentos, devoluções e entregas (ecrãs 25, 26, 27, 29, 30).
 * Tudo com dados reais: movimentos do armazém (levantamentos e devoluções) e entregas com o caminho
 * mais curto do OpenRouteService. As páginas gravam pela API (/api/v1/reservas/{id}/levantamento|devolucao).
 */
class OperacoesController extends Controller
{
    public function __construct(
        private readonly EntregasStaffService $entregasStaff,
        private readonly MovimentosService $movimentos,
        private readonly LevantamentoService $levantamentos,
        private readonly DevolucaoService $devolucoes,
    ) {}

    /** Ecrã 25: levantamentos do dia (GET /movimentos); as devoluções estão na aba Devoluções. */
    public function levantamentos(MovimentosRequest $request): Response
    {
        $day = $request->day();
        $m = $this->movimentos->day($day);
        $metrics = $m['metrics'];

        return Inertia::render('Staff/Levantamentos', [
            'date' => $m['date'],
            'today' => MovimentosService::today()->toDateString(),
            'stats' => [
                ['label' => __('Levantamentos hoje'), 'value' => (string) $metrics['pickups_today'], 'hint' => trans_choice(':count já concluído|:count já concluídos', $metrics['pickups_completed'])],
                // Só as que terminam no dia (como na aba Devoluções); as em atraso contam no cartão seguinte.
                ['label' => __('Devoluções hoje'), 'value' => (string) collect($m['devolucoes_hoje'])->where('collected', false)->where('end_date', $m['date'])->count(), 'hint' => __(':count em atraso', ['count' => $metrics['overdue']])],
                ['label' => __('Em atraso'), 'value' => (string) $metrics['overdue'], 'hint' => __('taxa de atraso aplicável')],
                ['label' => __('Avarias registadas'), 'value' => (string) $metrics['damages_reported_month'], 'hint' => __('este mês')],
            ],
            'pickups' => array_map(fn (array $p) => [
                'id' => $p['reservation_id'],
                'number' => $p['reference'],
                'customer' => $p['client_name'],
                'equipment' => $p['equipment_summary'],
                'time' => $p['pickup_datetime'] ? Carbon::parse($p['pickup_datetime'])->setTimezone(config('app.display_timezone'))->format('H:i') : '—',
                'status' => $p['status'] === 'picked_up' ? 'picked_up' : 'to_pick_up',
            ], $m['levantamentos_hoje']),
        ]);
    }

    /** Aba Devoluções: por conferir, em atraso, as do dia escolhido (hoje por omissão) e próximos 7 dias (componentes do ecrã 25). */
    public function devolucoes(MovimentosRequest $request): Response
    {
        $p = $this->movimentos->pendingReturns(day: $request->day());
        $m = $p['metrics'];
        $tz = config('app.display_timezone');

        $row = fn (array $r) => [
            'id' => $r['rental_id'],
            'number' => $r['reference'],
            'customer' => $r['client_name'],
            'equipment' => $r['equipment_summary'],
            'time' => match (true) {
                $r['collected'] => __('Recolhida'),
                $r['status'] === 'overdue' => self::shortDate($r['end_date']).' · '.trans_choice(':count dia|:count dias', $r['days_late']),
                $r['collection_scheduled_at'] !== null => self::shortDate($r['end_date']).' · '.__('recolha :time', ['time' => Carbon::parse($r['collection_scheduled_at'])->setTimezone($tz)->format('H:i')]),
                $r['end_date'] === $p['today'] => __('Hoje'),
                default => self::shortDate($r['end_date']),
            },
            'status' => match (true) {
                $r['collected'] => 'collected',
                $r['status'] === 'overdue' => 'late',
                $r['end_date'] === $p['today'] => 'to_return',
                default => 'scheduled',
            },
        ];

        return Inertia::render('Staff/Devolucoes', [
            'date' => $p['date'],
            'today' => $p['today'],
            'stats' => [
                ['label' => __('Por conferir'), 'value' => (string) $m['collected'], 'hint' => __('recolhidas pela carrinha')],
                ['label' => __('Em atraso'), 'value' => (string) $m['overdue'], 'hint' => __('taxa de atraso aplicável')],
                ['label' => __('Devoluções hoje'), 'value' => (string) $m['due_today'], 'hint' => __('no armazém ou por recolha')],
                ['label' => __('Avarias registadas'), 'value' => (string) $m['damages_reported_month'], 'hint' => __('este mês')],
            ],
            'sections' => [
                ['id' => 'por-conferir', 'title' => __('Por conferir'), 'rows' => array_map($row, $p['collected'])],
                ['id' => 'em-atraso', 'title' => __('Em atraso'), 'rows' => array_map($row, $p['overdue'])],
                [
                    'id' => 'dia',
                    'title' => $p['date'] === $p['today'] ? __('Devoluções de hoje') : __('Devoluções de :date', ['date' => self::shortDate($p['date'])]),
                    'rows' => array_map($row, $p['day']),
                    'always' => true,
                ],
                ['id' => 'proximas', 'title' => __('Próximos 7 dias'), 'rows' => array_map($row, $p['upcoming'])],
            ],
        ]);
    }

    /** Ecrã 26: registar o levantamento no armazém. */
    public function levantamento(int $reservation): Response
    {
        try {
            $d = $this->levantamentos->details($reservation);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        /** @var Reservation $r */
        $r = $d['reservation'];
        $rental = $d['rental'];
        $tz = config('app.display_timezone');

        return Inertia::render('Staff/RegistarLevantamento', ['pickup' => [
            'id' => $r->id,
            'number' => ReservaService::reference($r->id),
            'customer' => (string) ($r->user?->name ?? __('Cliente')),
            'phone' => self::phone($r->user?->phone),
            'start_date' => $r->items->map(fn ($i) => $i->start_date?->toDateString())->filter()->min(),
            'end_date' => $r->items->map(fn ($i) => $i->end_date?->toDateString())->filter()->max(),
            'time' => $r->pickup_datetime
                ? $r->pickup_datetime->copy()->setTimezone($tz)->format($d['pickup_day']?->isSameDay(MovimentosService::today()) ? 'H:i' : 'd/m/Y, H:i')
                : ($d['pickup_day']?->format('d/m/Y') ?? '—'),
            'status' => $rental !== null ? __('Levantado') : ($r->status === 'confirmed' ? __('Por levantar') : self::statusLabel($r->status)),
            'payment' => self::paymentLabel($d['payment_method']),
            'deposit' => in_array($d['deposit']['state'], ['held', 'charged', 'scheduled'], true) ? $d['deposit']['amount'] : 0,
            'items' => $r->items->map(fn ($i) => [
                'equipment_id' => (int) $i->equipment_id,
                'name' => (string) ($i->getAttribute('equipment_name') ?? __('Equipamento')),
                'detail' => trans_choice(':count unidade|:count unidades', (int) $i->quantity),
            ])->values()->all(),
            'blocker' => $d['blocker'],
            'picked_up' => $rental === null ? null : [
                'at' => $rental->picked_up_at?->copy()->setTimezone($tz)->format('d/m/Y, H:i'),
                'document' => ($rental->id_document_type === 'passport' ? __('Passaporte') : __('Cartão de cidadão')).($rental->id_document_number ? ' · '.$rental->id_document_number : ''),
                'notes' => $rental->pickup_notes,
            ],
        ]]);
    }

    /** Ecrã 27: registar a devolução (a partir do aluguer). */
    public function devolucao(int $rental): Response
    {
        try {
            $d = $this->devolucoes->details($rental);
        } catch (ModelNotFoundException) {
            abort(404);
        }

        /** @var Reservation $r */
        $r = $d['reservation'];
        $collection = $d['collection'];
        $tz = config('app.display_timezone');

        return Inertia::render('Staff/RegistarDevolucao', ['devolution' => [
            'id' => $d['rental']->id,
            'reservation_id' => $r->id,
            'number' => ReservaService::reference($r->id),
            'customer' => (string) ($r->user?->name ?? __('Cliente')),
            'due' => $d['due_day']?->toDateString(),
            'due_time' => $collection?->scheduled_at ? $collection->scheduled_at->copy()->setTimezone($tz)->format('H:i') : null,
            'collected_at' => $collection?->is_delivered && $collection->completed_at
                ? $collection->completed_at->copy()->setTimezone($tz)->format('d/m/Y, H:i')
                : null,
            'late_days' => $d['late_days'],
            'late_fee_per_day' => $d['late_fee_per_day'],
            'deposit' => $d['deposit'],
            'charge_method' => match ($d['payment_method']) {
                'credit_card' => $d['payment_method_label'] !== __('Cartão') ? $d['payment_method_label'] : __('cartão do cliente'),
                'mbway' => __('MB WAY (descontada da caução)'),
                'reference' => __('Multibanco (descontada da caução)'),
                default => __('sem pagamento registado'),
            },
            'card' => $d['payment_method'] === 'credit_card',
            'items' => $r->items->map(fn ($i) => [
                'key' => (string) $i->id,
                'equipment_id' => (int) $i->equipment_id,
                'name' => (string) ($i->getAttribute('equipment_name') ?? __('Equipamento')),
                'detail' => trans_choice(':count unidade|:count unidades', (int) $i->quantity),
                'quantity' => (int) $i->quantity,
            ])->values()->all(),
            'damage_types' => [__('Microfone sem sinal'), __('Dano físico'), __('Peça em falta'), __('Não liga'), __('Outro')],
            'severities' => [
                ['value' => 'low', 'label' => __('Baixa')],
                ['value' => 'medium', 'label' => __('Média')],
                ['value' => 'high', 'label' => __('Alta')],
            ],
        ]]);
    }

    /** "+351913222111" → "+351 913 222 111" (outros indicativos ficam como estão). */
    private static function phone(?string $phone): string
    {
        $phone = (string) $phone;

        return preg_match('/^\+351(\d{3})(\d{3})(\d{3})$/', $phone, $m) ? "+351 {$m[1]} {$m[2]} {$m[3]}" : $phone;
    }

    private static function paymentLabel(?string $method): string
    {
        return match ($method) {
            'credit_card' => __('Pago por cartão'),
            'mbway' => __('Pago por MB WAY'),
            'reference' => __('Pago por Multibanco'),
            default => __('Sem pagamento registado'),
        };
    }

    private static function statusLabel(?string $status): string
    {
        return match ($status) {
            'pending' => __('Por pagar'),
            'cancelled' => __('Cancelada'),
            'completed' => __('Concluída'),
            'in_progress' => __('Em curso'),
            default => __('Confirmada'),
        };
    }

    /** Aba Entregas (ecrã 29): só as entregas do dia, com a sua rota. O Admin vê a de um colaborador, só para consulta. */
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

        // O Admin escolhe de que colaborador vê o painel (só consulta); o Staff vê o seu.
        try {
            $collaborator = $this->entregasStaff->collaboratorFor($request->user(), $request->collaboratorId(), $request->day());
        } catch (ModelNotFoundException) {
            abort(404);
        } catch (AccessDeniedHttpException $e) {
            abort(403, $e->getMessage());
        }

        $plan = $this->entregasStaff->dayPlan($collaborator['id'] ?? null, $request->day(), $order, $request->boolean('refresh'), $type);
        $route = $plan['route'];
        $today = EntregasStaffService::today();
        $done = $plan['kpis']['deliveries_completed_today'];

        return Inertia::render($collections ? 'Staff/Recolhas' : 'Staff/Entregas', [
            'kind' => $collections ? 'recolhas' : 'entregas',
            'read_only' => EntregasStaffService::isReadOnly($request->user()),
            'collaborators' => $this->entregasStaff->collaborators($request->user()),
            'collaborator' => $collaborator,
            'date' => $plan['date'],
            'today' => $today->toDateString(),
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
                    : ($s['started_at'] !== null ? __('Em rota') : __('Agendada')),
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
            'order_notice' => $this->orderNotice($order, $route),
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
            'status' => $d['is_delivered'] ? ($collection ? __('Recolhida') : __('Entregue')) : ($d['started_at'] !== null ? __('Em rota') : __('Agendada')),
            'done' => $d['is_delivered'],
            'started' => $d['started_at'] !== null,
            'start_label' => $collection ? __('Iniciar recolha') : __('Iniciar entrega'),
            'back' => $collection ? 'ops.recolhas' : 'ops.entregas',
            // Admin: só consulta, e o "voltar" regressa ao painel do mesmo colaborador
            'read_only' => EntregasStaffService::isReadOnly($request->user()),
            'collaborator' => EntregasStaffService::isReadOnly($request->user()) ? $d['staff_id'] : null,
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

    /**
     * Explica porque é que a ordem escolhida não mudou nada: uma só paragem, serviço de mapas em baixo
     * (paragens pela hora marcada) ou o caminho mais curto coincide com a hora marcada.
     */
    private function orderNotice(string $order, array $route): ?string
    {
        $stops = $route['stops'];

        if ($order === EntregasStaffService::ORDER_TIME || count($stops) === 0) {
            return null;
        }
        if (count($stops) === 1) {
            return __('Só há uma paragem neste dia: a ordem é sempre a mesma.');
        }
        if ($route['distance_km'] === null) {
            return __('Não foi possível calcular o caminho mais curto agora (serviço de mapas indisponível): as paragens estão pela hora marcada. Experimenta “Recalcular rota” daqui a pouco.');
        }

        $byTime = collect($stops)->sortBy('scheduled_at')->pluck('delivery_id')->all();
        if ($byTime === array_column($stops, 'delivery_id')) {
            return __('Nesta ordem as paragens ficam iguais às da hora marcada: já é o caminho mais curto.');
        }

        return null;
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

        return $start->format('H:i').$dash.$start->copy()->addHours((int) config('mapas.janela_horas'))->format('H:i');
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
