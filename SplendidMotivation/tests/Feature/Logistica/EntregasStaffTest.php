<?php

namespace Tests\Feature\Logistica;

use App\Contracts\RouteProvider;
use App\Events\Reservas\ReservationCancelled;
use App\Jobs\Reservas\ExpirePendingReservations;
use App\Models\Delivery;
use App\Models\Equipment;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\FakeRouteProvider;
use Tests\TestCase;

/**
 * Painel de entregas do Staff: GET /api/v1/staff/entregas(/{id}) e páginas /ops/entregas
 * (logisticaopenapi_2.yaml). Paragens pela ordem do caminho mais curto; rotas falsas.
 */
class EntregasStaffTest extends TestCase
{
    use RefreshDatabase;

    private FakeRouteProvider $routes;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-12 08:00', 'Atlantic/Azores'));
        config(['app.display_timezone' => 'Atlantic/Azores', 'mapas.armazem' => ['nome' => 'Armazém', 'latitude' => 37.75, 'longitude' => -25.70]]);

        $this->routes = new FakeRouteProvider;
        $this->app->instance(RouteProvider::class, $this->routes);
        $this->staff = User::factory()->staff()->create();
    }

    /** Entrega hoje às $time (hora dos Açores) num ponto a uma certa distância do armazém. */
    private function delivery(string $time, float $lng, array $overrides = [], ?User $staff = null): Delivery
    {
        $client = User::factory()->create(['name' => 'Cliente '.$time, 'phone' => '+35191'.str_pad((string) random_int(0, 9_999_999), 7, '0', STR_PAD_LEFT)]);
        $reservation = Reservation::factory()->create(['user_id' => $client->id, 'status' => 'confirmed', 'delivery_method' => 'delivery']);
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id,
            'equipment_id' => Equipment::factory()->create(['name' => 'Coluna'])->id,
            'quantity' => 2,
        ]);

        return Delivery::factory()->create(array_replace([
            'reservations_id' => $reservation->id,
            'staff_id' => ($staff ?? $this->staff)->id,
            'is_delivered' => false,
            'completed_at' => null,
            'address' => "Rua {$time}",
            'postal_code' => '9500-000',
            'city' => 'Ponta Delgada',
            'latitude' => 37.75,
            'longitude' => $lng,
            'scheduled_at' => Carbon::parse("2026-12-12 {$time}", 'Atlantic/Azores')->utc(),
        ], $overrides));
    }

    /** Três entregas: por hora longe → perto → meio; o caminho mais curto é perto → meio → longe. */
    private function threeDeliveries(): array
    {
        return [
            'longe' => $this->delivery('09:00', -25.40),
            'perto' => $this->delivery('11:00', -25.68),
            'meio' => $this->delivery('13:00', -25.55),
        ];
    }

    public function test_requires_authentication_and_staff_role(): void
    {
        $this->getJson('/api/v1/staff/entregas')->assertUnauthorized();
        $this->getJson('/api/v1/staff/entregas/1')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/v1/staff/entregas')->assertForbidden();
    }

    public function test_default_order_is_by_scheduled_time(): void
    {
        ['longe' => $longe, 'perto' => $perto, 'meio' => $meio] = $this->threeDeliveries();

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas')
            ->assertOk()
            ->assertJsonPath('route.order', 'hora')
            ->assertJsonPath('route.optimized', false)
            ->assertJsonPath('route.stops.0.delivery_id', $longe->id)
            ->assertJsonPath('route.stops.1.delivery_id', $perto->id)
            ->assertJsonPath('route.stops.2.delivery_id', $meio->id)
            ->assertJsonPath('route.late_stops', 0)
            ->assertJsonPath('route.stops.0.on_time', true)
            ->assertJsonCount(5, 'route.path');

        $this->assertSame(0, $this->routes->optimizeCalls); // pela hora não há otimização
    }

    public function test_shortest_route_ignoring_times_can_be_late(): void
    {
        ['longe' => $longe, 'perto' => $perto, 'meio' => $meio] = $this->threeDeliveries();
        $this->delivery('10:00', -25.60, staff: User::factory()->staff()->create()); // de outro colaborador
        $this->delivery('10:00', -25.60, ['scheduled_at' => now()->addDays(2)]);     // daqui a 2 dias

        $response = $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas?order=distancia')->assertOk();

        $response->assertJsonPath('kpis', ['deliveries_today' => 3, 'collections_today' => 0, 'deliveries_completed_today' => 0, 'next_7_days_total' => 1])
            ->assertJsonPath('route.order', 'distancia')
            ->assertJsonPath('route.optimized', true)
            // perto (11:00) → meio (13:00) → longe (janela 09:00–11:00): chega depois das 13:00, fora da janela
            ->assertJsonPath('route.late_stops', 1)
            ->assertJsonPath('route.stops.2.on_time', false)
            ->assertJsonPath('route.stops.0.on_time', true)
            ->assertJsonPath('route.total_stops', 3)
            ->assertJsonPath('route.origin.latitude', 37.75)
            ->assertJsonPath('route.stops.0.delivery_id', $perto->id)
            ->assertJsonPath('route.stops.1.delivery_id', $meio->id)
            ->assertJsonPath('route.stops.2.delivery_id', $longe->id)
            ->assertJsonPath('route.stops.0.stop_number', 1)
            ->assertJsonPath('route.stops.0.client_name', 'Cliente 11:00')
            ->assertJsonPath('route.stops.0.equipment_summary', 'Coluna ×2')
            ->assertJsonPath('route.stops.0.leg_distance_km', 2) // armazém → perto: 0,02° = 2 km
            ->assertJsonPath('route.distance_km', 60)            // ida até ao mais longe e volta: 30 + 30 km
            ->assertJsonPath('upcoming_days.0.date', '2026-12-14')
            ->assertJsonCount(5, 'route.path'); // armazém → 3 paragens → armazém

        $this->assertSame([], $this->routes->lastWindows); // ignora as horas
    }

    public function test_optimized_order_respects_the_time_windows(): void
    {
        $longe = $this->delivery('09:00', -25.40);
        $perto = $this->delivery('11:00', -25.68);
        $meio = $this->delivery('09:00', -25.55);

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas?order=otimizada')
            ->assertOk()
            ->assertJsonPath('route.order', 'otimizada')
            ->assertJsonPath('route.stops.0.delivery_id', $meio->id)  // janela 09:00, mais perto
            ->assertJsonPath('route.stops.1.delivery_id', $longe->id) // janela 09:00
            ->assertJsonPath('route.stops.2.delivery_id', $perto->id) // janela 11:00
            ->assertJsonPath('route.late_stops', 0);

        $windows = $this->routes->lastWindows;
        $this->assertCount(3, $windows);
        $this->assertSame([
            Carbon::parse('2026-12-12 11:00', 'Atlantic/Azores')->getTimestamp(),
            Carbon::parse('2026-12-12 13:00', 'Atlantic/Azores')->getTimestamp(), // janela de 2 h
        ], $windows[$perto->id]);
    }

    public function test_collections_are_stops_too(): void
    {
        $delivery = $this->delivery('09:00', -25.68);
        $collection = $this->delivery('18:00', -25.60, ['type' => 'collection', 'delivery_fee' => 0]);

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas')
            ->assertJsonPath('kpis.deliveries_today', 1)
            ->assertJsonPath('kpis.collections_today', 1)
            ->assertJsonPath('route.stops.0.type', 'delivery')
            ->assertJsonPath('route.stops.1.type', 'collection')
            ->assertJsonPath('route.stops.1.delivery_id', $collection->id);

        $this->actingAs($this->staff)->get('/ops/entregas')
            ->assertInertia(fn (Assert $page) => $page
                ->has('stops', 1) // a aba Entregas só mostra entregas; as recolhas estão na aba Recolhas
                ->where('stops.0.type', 'Entrega')
                ->where('stats.1.label', 'Recolhas hoje')
                ->where('stats.1.value', '1')
                ->etc());

        $this->actingAs($this->staff)->get("/ops/entregas/{$collection->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('delivery.type', 'Recolha')
                ->where('delivery.items_title', 'A recolher')
                ->etc());

        $this->assertSame('delivery', $delivery->fresh()->type);
    }

    public function test_tabs_filter_deliveries_and_collections(): void
    {
        $delivery = $this->delivery('09:00', -25.68);
        $collection = $this->delivery('18:00', -25.60, ['type' => 'collection', 'delivery_fee' => 0]);

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas?type=collection')
            ->assertOk()
            ->assertJsonPath('type', 'collection')
            ->assertJsonPath('route.total_stops', 1)
            ->assertJsonPath('route.stops.0.delivery_id', $collection->id)
            ->assertJsonPath('kpis.deliveries_today', 1) // os KPIs contam o dia inteiro
            ->assertJsonPath('kpis.collections_today', 1);

        $this->actingAs($this->staff)->get('/ops/entregas')
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Entregas')
                ->where('kind', 'entregas')->has('stops', 1)->where('stops.0.id', $delivery->id)->etc());

        $this->actingAs($this->staff)->get('/ops/recolhas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Recolhas')
                ->where('kind', 'recolhas')
                ->has('stops', 1)
                ->where('stops.0.id', $collection->id)
                ->where('stops.0.type', 'Recolha')
                ->where('stats.0.label', 'Recolhas hoje')
                ->etc());

        $this->actingAs($this->staff)->get("/ops/entregas/{$collection->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('delivery.back', 'ops.recolhas')
                ->where('delivery.complete_label', 'Marcar como recolhida')
                ->where('delivery.stop', fn ($stop) => str_starts_with($stop, 'Recolha · paragem 1 de 1'))
                ->etc());

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas?type=outra')
            ->assertUnprocessable()->assertJsonValidationErrors('type');
    }

    public function test_starting_a_stop_puts_it_en_route_and_tells_the_team(): void
    {
        $delivery = $this->delivery('09:00', -25.68);
        $admin = User::factory()->admin()->create();

        $this->postJson("/api/v1/staff/entregas/{$delivery->id}/inicio")->assertUnauthorized();
        $this->actingAs(User::factory()->staff()->create())->postJson("/api/v1/staff/entregas/{$delivery->id}/inicio")->assertForbidden();
        $this->actingAs($this->staff)->postJson('/api/v1/staff/entregas/9999/inicio')->assertNotFound();

        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$delivery->id}/inicio")
            ->assertOk()
            ->assertJsonPath('message', 'Entrega iniciada.')
            ->assertJsonPath('delivery.is_delivered', false);

        $this->assertNotNull($delivery->fresh()->started_at);
        $this->assertDatabaseHas('notifications', ['users_id' => $admin->id, 'type' => 'delivery', 'title' => 'Entrega iniciada']);
        $this->assertDatabaseMissing('notifications', ['users_id' => $this->staff->id, 'title' => 'Entrega iniciada']);

        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$delivery->id}/inicio")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Esta entrega já foi iniciada.');

        // Recolha antes de o equipamento estar com o cliente: não pode começar.
        $collection = $this->delivery('18:00', -25.60, ['type' => 'collection', 'delivery_fee' => 0]);
        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$collection->id}/inicio")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'O equipamento ainda não foi entregue: conclua primeiro a entrega.');
    }

    public function test_completing_a_delivery_starts_the_rental(): void
    {
        $delivery = $this->delivery('09:00', -25.68);

        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$delivery->id}/concluido")
            ->assertOk()
            ->assertJsonPath('message', 'Entrega concluída.')
            ->assertJsonPath('delivery.is_delivered', true);

        $this->assertNotNull($delivery->fresh()->completed_at);
        $this->assertSame('in_progress', Reservation::query()->find($delivery->reservations_id)->status);
        $this->assertDatabaseHas('rentals', ['reservation_id' => $delivery->reservations_id, 'staff_id' => $this->staff->id, 'status' => 'active']);

        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$delivery->id}/concluido")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Esta entrega já está concluída.');
    }

    public function test_completing_a_collection_keeps_the_rental_for_the_return_check(): void
    {
        $collection = $this->delivery('18:00', -25.60, ['type' => 'collection', 'delivery_fee' => 0]);
        Reservation::query()->whereKey($collection->reservations_id)->update(['status' => 'in_progress']);

        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$collection->id}/concluido")
            ->assertOk()
            ->assertJsonPath('message', 'Recolha concluída.');

        $this->assertTrue($collection->fresh()->is_delivered);
        // a reserva só fica concluída depois de conferida nas Devoluções
        $this->assertSame('in_progress', Reservation::query()->find($collection->reservations_id)->status);
        $this->assertDatabaseMissing('rentals', ['reservation_id' => $collection->reservations_id]);
    }

    public function test_actions_are_only_for_the_assigned_staff(): void
    {
        $other = $this->delivery('10:00', -25.60, staff: User::factory()->staff()->create());

        $this->postJson("/api/v1/staff/entregas/{$other->id}/concluido")->assertUnauthorized();
        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$other->id}/concluido")->assertForbidden();
        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$other->id}/problema", ['issue_description' => 'Pneu furado'])->assertForbidden();
        $this->actingAs($this->staff)->postJson('/api/v1/staff/entregas/9999/concluido')->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson("/api/v1/staff/entregas/{$other->id}/concluido")->assertForbidden();

        $this->assertFalse($other->fresh()->is_delivered);
    }

    public function test_reporting_a_problem_appends_to_the_notes(): void
    {
        $delivery = $this->delivery('09:00', -25.68, ['notes' => 'Portão norte.']);

        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$delivery->id}/problema", ['issue_description' => 'Cliente ausente e sem resposta ao telefone.'])
            ->assertOk()
            ->assertJsonPath('message', 'Problema registado. O administrador vai ser avisado.');

        $notes = $delivery->fresh()->notes;
        $this->assertStringStartsWith('Portão norte.', $notes);
        $this->assertStringContainsString('[Problema 12/12/2026 08:00 · '.$this->staff->name.'] Cliente ausente e sem resposta ao telefone.', $notes);

        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$delivery->id}/problema", ['issue_description' => 'ok'])
            ->assertUnprocessable()->assertJsonValidationErrors('issue_description');
    }

    public function test_order_is_validated(): void
    {
        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas?order=aleatoria')
            ->assertUnprocessable()->assertJsonValidationErrors('order');
    }

    public function test_route_is_cached_until_refresh(): void
    {
        $this->threeDeliveries();

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas?order=distancia')->assertOk();
        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas?order=distancia')->assertOk();
        $this->assertSame(1, $this->routes->optimizeCalls);

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas?order=distancia&refresh=1')->assertOk();
        $this->assertSame(2, $this->routes->optimizeCalls);
    }

    public function test_maps_down_keeps_the_list_by_scheduled_time(): void
    {
        ['longe' => $longe] = $this->threeDeliveries();
        $this->routes->fail = true;

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas?order=otimizada')
            ->assertOk()
            ->assertJsonPath('route.optimized', false)
            ->assertJsonPath('route.path', null)
            ->assertJsonPath('route.stops.0.estimated_arrival', null)
            ->assertJsonPath('route.distance_km', null)
            ->assertJsonPath('route.stops.0.delivery_id', $longe->id) // 09:00 primeiro
            ->assertJsonPath('route.stops.0.leg_distance_km', null);
    }

    public function test_day_uses_the_azores_timezone_and_date_filter(): void
    {
        // 23:30 nos Açores = 00:30 UTC do dia seguinte: continua a ser uma entrega do dia 12.
        $late = $this->delivery('23:30', -25.60);
        $this->delivery('10:00', -25.60, ['scheduled_at' => Carbon::parse('2026-12-13 10:00', 'Atlantic/Azores')->utc()]);

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas')
            ->assertJsonPath('route.total_stops', 1)
            ->assertJsonPath('route.stops.0.delivery_id', $late->id);

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas?date=2026-12-13')
            ->assertJsonPath('route.total_stops', 1);

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas?date=13-12-2026')
            ->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_no_deliveries_means_an_empty_route(): void
    {
        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas')
            ->assertOk()
            ->assertJsonPath('route.total_stops', 0)
            ->assertJsonPath('route.stops', [])
            ->assertJsonPath('route.path', null);

        $this->assertSame(0, $this->routes->optimizeCalls);
    }

    public function test_detail_has_the_leg_from_the_previous_stop(): void
    {
        ['meio' => $meio] = $this->threeDeliveries();

        $this->actingAs($this->staff)->getJson("/api/v1/staff/entregas/{$meio->id}?order=distancia")
            ->assertOk()
            ->assertJsonPath('id', $meio->id)
            ->assertJsonPath('type', 'delivery')
            ->assertJsonPath('order_reference', sprintf('#%04d', $meio->reservations_id))
            ->assertJsonPath('stop_info.current_stop', 2)
            ->assertJsonPath('stop_info.total_stops', 3)
            ->assertJsonPath('stop_info.order', 'distancia')
            ->assertJsonPath('client.name', 'Cliente 13:00')
            ->assertJsonPath('client.phone', User::query()->where('name', 'Cliente 13:00')->value('phone'))
            ->assertJsonPath('items_to_deliver.0.name', 'Coluna')
            ->assertJsonPath('items_to_deliver.0.quantity', 2)
            ->assertJsonPath('leg.from', 'Rua 11:00') // vem da paragem 1
            ->assertJsonPath('leg.distance_km', 13)
            ->assertJsonPath('leg.steps.0.instruction', 'Siga em frente');

        // pela hora marcada (por omissão) o meio é a 3.ª paragem e vem do "perto"
        $this->actingAs($this->staff)->getJson("/api/v1/staff/entregas/{$meio->id}")
            ->assertJsonPath('stop_info.current_stop', 3)
            ->assertJsonPath('stop_info.order', 'hora');
    }

    public function test_detail_is_only_for_the_assigned_staff(): void
    {
        $other = $this->delivery('10:00', -25.60, staff: User::factory()->staff()->create());

        $this->actingAs($this->staff)->getJson("/api/v1/staff/entregas/{$other->id}")->assertForbidden();
        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas/9999')->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson("/api/v1/staff/entregas/{$other->id}")->assertForbidden();
    }

    public function test_deliveries_page_explains_when_the_order_cannot_change(): void
    {
        $this->threeDeliveries();

        $this->actingAs($this->staff)->get('/ops/entregas?ordem=distancia')
            ->assertInertia(fn (Assert $page) => $page->where('order_notice', null)->etc());

        $this->routes->fail = true;
        $this->actingAs($this->staff)->get('/ops/entregas?ordem=otimizada&refresh=1')
            ->assertInertia(fn (Assert $page) => $page->where('order', 'otimizada')
                ->where('order_notice', fn ($notice) => str_starts_with($notice, 'Não foi possível calcular o caminho mais curto agora'))
                ->etc());

        // Por hora marcada não há nada a explicar.
        $this->actingAs($this->staff)->get('/ops/entregas')
            ->assertInertia(fn (Assert $page) => $page->where('order_notice', null)->etc());
    }

    public function test_deliveries_page_follows_the_chosen_order(): void
    {
        ['perto' => $perto] = $this->threeDeliveries();
        $perto->update(['started_at' => now()]); // só fica "Em rota" depois de o colaborador a iniciar

        $this->actingAs($this->staff)->get('/ops/entregas')
            ->assertInertia(fn (Assert $page) => $page->where('order', 'hora')->has('orders', 3)->etc());

        $this->actingAs($this->staff)->get('/ops/entregas?ordem=distancia')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Entregas')
                ->where('order', 'distancia')
                ->where('date', '2026-12-12')
                ->has('stops', 3)
                ->where('stops.0.id', $perto->id)
                ->where('stops.0.order', 1)
                ->where('stops.0.status', 'Em rota')
                ->where('stops.1.status', 'Agendada')
                ->where('stops.0.window', '11:00 – 13:00')
                ->where('stats.3.value', '60 km')
                ->where('route', '3 paragens · 60 km · ~1h40 de condução · caminho mais curto, sem contar as horas (OpenRouteService)')
                ->where('late_stops', 1)
                ->where('stops.2.late', true)
                ->has('map.path', 5)
                ->where('map.stops.0.label', '1')
                ->where('today', '2026-12-12')
                ->etc());
    }

    public function test_delivery_page_shows_directions(): void
    {
        ['perto' => $perto] = $this->threeDeliveries();

        $this->actingAs($this->staff)->get("/ops/entregas/{$perto->id}?ordem=distancia")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/EntregaEmCurso')
                ->where('delivery.stop', 'Entrega · paragem 1 de 3 · janela 11:00–13:00 · Rua 11:00, Ponta Delgada')
                ->where('delivery.order', 'distancia')
                ->where('delivery.map.from.label', 'S')
                ->where('delivery.map.to.label', '1')
                ->where('delivery.directions.0.text', 'Siga em frente')
                ->where('delivery.directions.1.icon', 'flag')
                ->where('delivery.items.0.name', 'Coluna ×2')
                ->etc());

        $other = $this->delivery('10:00', -25.60, staff: User::factory()->staff()->create());
        $this->actingAs($this->staff)->get("/ops/entregas/{$other->id}")->assertForbidden();
    }

    public function test_stops_of_unpaid_or_cancelled_reservations_are_hidden_and_cannot_be_completed(): void
    {
        $paid = $this->delivery('10:00', -25.60);
        $unpaid = $this->delivery('09:00', -25.62);
        Reservation::query()->whereKey($unpaid->reservations_id)->update(['status' => 'pending']);
        $cancelled = $this->delivery('11:00', -25.65);
        Reservation::query()->whereKey($cancelled->reservations_id)->update(['status' => 'cancelled']);

        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas')
            ->assertOk()
            ->assertJsonPath('kpis.deliveries_today', 1)
            ->assertJsonPath('route.stops.0.delivery_id', $paid->id)
            ->assertJsonCount(1, 'route.stops');

        foreach ([$unpaid, $cancelled] as $stop) {
            $this->actingAs($this->staff)->getJson("/api/v1/staff/entregas/{$stop->id}")->assertNotFound();
            $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$stop->id}/concluido")
                ->assertUnprocessable()
                ->assertJsonPath('errors.delivery.0', 'Esta reserva não está paga ou foi cancelada: o equipamento não sai do armazém.');
        }

        $this->assertSame(0, Rental::query()->count());
        $this->assertFalse($unpaid->fresh()->is_delivered);
    }

    public function test_a_collection_needs_the_equipment_to_be_with_the_client(): void
    {
        $delivery = $this->delivery('09:00', -25.60);
        $collection = $this->delivery('16:00', -25.60, ['type' => Delivery::TYPE_COLLECTION, 'reservations_id' => $delivery->reservations_id]);

        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$collection->id}/concluido")
            ->assertUnprocessable()
            ->assertJsonPath('errors.delivery.0', 'O equipamento ainda não foi entregue: conclua primeiro a entrega.');

        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$delivery->id}/concluido")->assertOk();
        $this->assertSame('in_progress', Reservation::query()->find($delivery->reservations_id)->status);
        $this->actingAs($this->staff)->postJson("/api/v1/staff/entregas/{$collection->id}/concluido")->assertOk();
    }

    public function test_cancelling_or_expiring_a_reservation_unassigns_its_pending_stops(): void
    {
        $cancelled = $this->delivery('09:00', -25.60);
        $done = $this->delivery('10:00', -25.60, ['is_delivered' => true, 'completed_at' => now(), 'reservations_id' => $cancelled->reservations_id]);
        $expired = $this->delivery('11:00', -25.60);
        Reservation::query()->whereKey($expired->reservations_id)->update(['status' => 'pending', 'expires_at' => now()->subHour()]);

        // (as regras de cancelamento estão testadas nas Reservas; aqui interessa o evento)
        $reservation = Reservation::query()->find($cancelled->reservations_id);
        $reservation->update(['status' => 'cancelled']);
        ReservationCancelled::dispatch($reservation, 'change_of_plans');
        dispatch(new ExpirePendingReservations);

        $this->assertNull($cancelled->fresh()->staff_id);
        $this->assertNull($expired->fresh()->staff_id);
        $this->assertSame($this->staff->id, $done->fresh()->staff_id); // a que já foi feita fica com quem a fez
    }

    public function test_admin_sees_a_collaborators_panel_read_only(): void
    {
        $admin = User::factory()->admin()->create();
        $semParagens = User::factory()->staff()->create(['name' => 'Ana Sem Paragens']);
        $this->staff->update(['name' => 'Bruno Com Paragens']);
        ['longe' => $longe] = $this->threeDeliveries();

        // por omissão, o primeiro colaborador (por nome) com paragens nesse dia
        $this->actingAs($admin)->getJson('/api/v1/staff/entregas')
            ->assertOk()
            ->assertJsonPath('read_only', true)
            ->assertJsonPath('staff_id', $this->staff->id)
            ->assertJsonPath('route.total_stops', 3)
            ->assertJsonPath('route.stops.0.address', $longe->address);

        // o colaborador escolhido
        $this->actingAs($admin)->getJson("/api/v1/staff/entregas?staff_id={$semParagens->id}")
            ->assertOk()
            ->assertJsonPath('staff_id', $semParagens->id)
            ->assertJsonPath('route.total_stops', 0);

        // quem não é do Staff (cliente ou Admin) não é colaborador
        $this->actingAs($admin)->getJson('/api/v1/staff/entregas?staff_id='.User::factory()->create()->id)->assertNotFound();
        $this->actingAs($admin)->getJson("/api/v1/staff/entregas?staff_id={$admin->id}")->assertNotFound();
        $this->actingAs($admin)->getJson('/api/v1/staff/entregas?staff_id=abc')->assertUnprocessable();

        // o Staff só vê o seu painel
        $this->actingAs($this->staff)->getJson('/api/v1/staff/entregas')->assertJsonPath('read_only', false);
        $this->actingAs($this->staff)->getJson("/api/v1/staff/entregas?staff_id={$this->staff->id}")->assertOk();
        $this->actingAs($this->staff)->getJson("/api/v1/staff/entregas?staff_id={$semParagens->id}")->assertForbidden();
    }

    public function test_admin_sees_any_stop_but_cannot_act_on_it(): void
    {
        $admin = User::factory()->admin()->create();
        ['perto' => $perto] = $this->threeDeliveries();

        $this->actingAs($admin)->getJson("/api/v1/staff/entregas/{$perto->id}")
            ->assertOk()
            ->assertJsonPath('staff_id', $this->staff->id)
            ->assertJsonPath('address', $perto->address)
            ->assertJsonPath('stop_info.current_stop', 2);

        foreach (['inicio', 'concluido'] as $action) {
            $this->actingAs($admin)->postJson("/api/v1/staff/entregas/{$perto->id}/{$action}")
                ->assertForbidden()
                ->assertJsonPath('message', 'O Admin só pode consultar as entregas e recolhas: quem as inicia e conclui é o colaborador atribuído.');
        }
        $this->actingAs($admin)->postJson("/api/v1/staff/entregas/{$perto->id}/problema", ['issue_description' => 'Cliente ausente na morada.'])
            ->assertForbidden();

        $fresh = $perto->fresh();
        $this->assertNull($fresh->started_at);
        $this->assertFalse($fresh->is_delivered);
        $this->assertSame($perto->notes, $fresh->notes);
        $this->assertSame(0, Rental::query()->count());
    }

    public function test_admin_pages_choose_the_collaborator_and_are_read_only(): void
    {
        $admin = User::factory()->admin()->create();
        $outro = User::factory()->staff()->create(['name' => 'Zé Outro']);
        $this->staff->update(['name' => 'Bruno Com Paragens']);
        ['perto' => $perto] = $this->threeDeliveries();
        $collection = $this->delivery('16:00', -25.60, ['type' => Delivery::TYPE_COLLECTION]);

        $this->actingAs($admin)->get('/ops/entregas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Entregas')
                ->where('read_only', true)
                ->where('collaborator', ['id' => $this->staff->id, 'name' => 'Bruno Com Paragens'])
                ->where('collaborators', [
                    ['id' => $this->staff->id, 'name' => 'Bruno Com Paragens'],
                    ['id' => $outro->id, 'name' => 'Zé Outro'],
                ])
                ->has('stops', 3)
                ->etc());

        $this->actingAs($admin)->get("/ops/recolhas?colaborador={$this->staff->id}")
            ->assertInertia(fn (Assert $page) => $page->component('Staff/Recolhas')
                ->where('collaborator.id', $this->staff->id)
                ->has('stops', 1)
                ->where('stops.0.id', $collection->id)
                ->etc());

        $this->actingAs($admin)->get("/ops/entregas?colaborador={$outro->id}")
            ->assertInertia(fn (Assert $page) => $page->where('collaborator.id', $outro->id)->has('stops', 0)->etc());
        $this->actingAs($admin)->get('/ops/entregas?colaborador=999999')->assertNotFound();

        $this->actingAs($admin)->get("/ops/entregas/{$perto->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Staff/EntregaEmCurso')
                ->where('delivery.read_only', true)
                ->where('delivery.collaborator', $this->staff->id)
                ->etc());

        // o Staff continua com o seu painel e com as ações
        $this->actingAs($this->staff)->get('/ops/entregas')
            ->assertInertia(fn (Assert $page) => $page->where('read_only', false)->where('collaborators', [])->etc());
        $this->actingAs($this->staff)->get("/ops/entregas/{$perto->id}")
            ->assertInertia(fn (Assert $page) => $page->where('delivery.read_only', false)->where('delivery.collaborator', null)->etc());
        $this->actingAs($this->staff)->get("/ops/entregas?colaborador={$outro->id}")->assertForbidden();
    }

    public function test_admin_without_staff_sees_an_empty_panel(): void
    {
        $this->staff->update(['role' => 'user']);

        $this->actingAs(User::factory()->admin()->create())->get('/ops/entregas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('collaborator', null)->where('collaborators', [])->has('stops', 0)->etc());
    }
}
