<?php

namespace Tests\Feature\Logistica;

use App\Models\Devolution;
use App\Models\DevolutionItem;
use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Services\Equipamentos\CatalogoService;
use App\Services\Equipamentos\ManutencaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Manutenções (logisticaopenapi_2.yaml): GET/POST /manutencoes e POST /manutencoes/{id}/concluir,
 * e o efeito no stock (previsão de fim).
 */
class ManutencoesApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Equipment $fog;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Atlantic/Azores']);
        $this->travelTo(Carbon::parse('2026-12-12 10:00', 'Atlantic/Azores'));
        $this->admin = User::factory()->admin()->create();
        $this->fog = Equipment::factory()->create(['name' => 'Máquina de Fumo 1500W', 'stock_total' => 3, 'is_active' => true]);
    }

    private function maintenance(array $overrides = []): Maintenance
    {
        return Maintenance::factory()->create(array_replace([
            'equipment_id' => $this->fog->id, 'staff_id' => $this->admin->id, 'quantity' => 1, 'type' => 'corrective',
            'description' => 'Avaria na bomba', 'status' => 'in_progress', 'started_at' => now()->subDays(2),
            'expected_end_at' => null, 'completed_at' => null, 'cost' => null,
        ], $overrides));
    }

    private function damagedItem(): DevolutionItem
    {
        $rental = Rental::factory()->create(['staff_id' => $this->admin->id]);
        $devolution = Devolution::factory()->create(['rental_id' => $rental->id, 'staff_id' => $this->admin->id]);

        return DevolutionItem::factory()->create(['devolutions_id' => $devolution->id, 'equipment_id' => $this->fog->id, 'condition_status' => 'damaged']);
    }

    public function test_requires_authentication_and_staff_or_admin(): void
    {
        $m = $this->maintenance();

        $this->getJson('/api/v1/manutencoes')->assertUnauthorized();
        $this->postJson('/api/v1/manutencoes', [])->assertUnauthorized();
        $this->postJson("/api/v1/manutencoes/{$m->id}/concluir")->assertUnauthorized();

        $client = User::factory()->create();
        $this->actingAs($client)->getJson('/api/v1/manutencoes')->assertForbidden();
        $this->actingAs($client)->postJson('/api/v1/manutencoes', [])->assertForbidden();
        $this->actingAs($client)->postJson("/api/v1/manutencoes/{$m->id}/concluir")->assertForbidden();

        $this->actingAs(User::factory()->staff()->create())->getJson('/api/v1/manutencoes')->assertOk();
    }

    public function test_lists_with_metrics_filters_and_open_ones_first(): void
    {
        $open = $this->maintenance(['quantity' => 2]);
        $scheduled = $this->maintenance(['type' => 'preventive', 'status' => 'scheduled', 'description' => 'Revisão semestral', 'started_at' => now()->addDays(5)]);
        $this->maintenance(['status' => 'completed', 'completed_at' => now()->subDay(), 'cost' => 85.5]);
        $this->maintenance(['status' => 'completed', 'completed_at' => now()->subMonth(), 'cost' => 1000]); // outro mês

        // Duas avarias da devolução: uma resolvida (manutenção concluída), outra não.
        $this->maintenance(['status' => 'completed', 'completed_at' => now(), 'devolution_item_id' => $this->damagedItem()->id]);
        $this->damagedItem();

        $this->actingAs($this->admin)->getJson('/api/v1/manutencoes')->assertOk()
            ->assertJsonPath('metrics.under_maintenance', 2)
            ->assertJsonPath('metrics.scheduled', 1)
            ->assertJsonPath('metrics.unresolved_breakdowns', 1)
            ->assertJsonPath('metrics.cost_this_month', 85.5)
            ->assertJsonCount(5, 'maintenance_list')
            ->assertJsonPath('maintenance_list.0.id', $open->id)
            ->assertJsonPath('maintenance_list.0.equipment_name', 'Máquina de Fumo 1500W')
            ->assertJsonPath('maintenance_list.1.id', $scheduled->id)
            ->assertJsonStructure(['maintenance_list' => [['id', 'staff_id', 'equipment_id', 'equipment_name', 'quantity', 'type', 'description', 'status', 'started_at', 'expected_end_at', 'completed_at', 'cost', 'created_at', 'updated_at']]]);

        $this->actingAs($this->admin)->getJson('/api/v1/manutencoes?type=preventive')->assertOk()->assertJsonCount(1, 'maintenance_list');
        $this->actingAs($this->admin)->getJson('/api/v1/manutencoes?status=completed')->assertOk()->assertJsonCount(3, 'maintenance_list');
        $this->actingAs($this->admin)->getJson('/api/v1/manutencoes?search=semestral')->assertOk()->assertJsonPath('maintenance_list.0.id', $scheduled->id);
        $this->actingAs($this->admin)->getJson('/api/v1/manutencoes?search=fumo')->assertOk()->assertJsonCount(5, 'maintenance_list');
        $this->actingAs($this->admin)->getJson('/api/v1/manutencoes?status=waiting')->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_schedules_a_maintenance(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/manutencoes', [
            'equipment_id' => $this->fog->id, 'quantity' => 2, 'type' => 'preventive', 'description' => 'Limpeza e calibração',
            'started_at' => '2026-12-20T09:00:00Z', 'expected_end_at' => '2026-12-21T18:00:00Z',
        ])->assertCreated()
            ->assertJsonPath('message', 'Manutenção agendada com sucesso.')
            ->assertJsonPath('maintenance.status', 'scheduled')
            ->assertJsonPath('maintenance.staff_id', $this->admin->id)
            ->assertJsonPath('maintenance.quantity', 2)
            ->assertJsonPath('maintenance.equipment_name', 'Máquina de Fumo 1500W')
            ->assertJsonPath('maintenance.expected_end_at', '2026-12-21T18:00:00+00:00');
    }

    public function test_schedule_validation(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/manutencoes', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['equipment_id', 'type', 'description', 'started_at']);

        $base = ['equipment_id' => $this->fog->id, 'type' => 'corrective', 'description' => 'x', 'started_at' => '2026-12-20T09:00:00Z'];

        $this->actingAs($this->admin)->postJson('/api/v1/manutencoes', $base + ['expected_end_at' => '2026-12-19T09:00:00Z'])
            ->assertUnprocessable()->assertJsonValidationErrors('expected_end_at');
        $this->actingAs($this->admin)->postJson('/api/v1/manutencoes', $base + ['quantity' => 4])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->actingAs($this->admin)->postJson('/api/v1/manutencoes', ['equipment_id' => 999999] + $base)
            ->assertUnprocessable()->assertJsonValidationErrors('equipment_id');
        $this->actingAs($this->admin)->postJson('/api/v1/manutencoes', $base + ['status' => 'completed'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_completes_a_maintenance_and_frees_the_stock(): void
    {
        $staff = User::factory()->staff()->create();
        $m = $this->maintenance(['quantity' => 3, 'staff_id' => $staff->id]);
        $catalogo = app(CatalogoService::class);

        $this->assertSame(0, (int) $catalogo->inventory()->firstWhere('id', $this->fog->id)->available_quantity);

        $this->actingAs($this->admin)->postJson("/api/v1/manutencoes/{$m->id}/concluir", ['cost' => 120])
            ->assertOk()
            ->assertJsonPath('message', 'Manutenção concluída com sucesso. Equipamento disponível.')
            ->assertJsonPath('maintenance.status', 'completed')
            ->assertJsonPath('maintenance.cost', 120)
            ->assertJsonPath('maintenance.completed_at', now()->utc()->toIso8601String());

        $this->assertSame(3, (int) $catalogo->inventory()->firstWhere('id', $this->fog->id)->available_quantity);
        // quem a abriu é avisado
        $this->assertDatabaseHas('notifications', ['users_id' => $staff->id, 'title' => 'Manutenção concluída']);

        $this->actingAs($this->admin)->postJson("/api/v1/manutencoes/{$m->id}/concluir")
            ->assertUnprocessable()->assertJsonValidationErrors(['maintenance' => 'já se encontra concluída']);
        $this->actingAs($this->admin)->postJson('/api/v1/manutencoes/999999/concluir')->assertNotFound();
        $this->actingAs($this->admin)->postJson("/api/v1/manutencoes/{$this->maintenance()->id}/concluir", ['completed_at' => now()->addDay()->toIso8601String()])
            ->assertUnprocessable()->assertJsonValidationErrors('completed_at');
    }

    public function test_expected_end_bounds_the_days_taken_from_stock(): void
    {
        $catalogo = app(CatalogoService::class);

        // Agendada 20–21 dez com as 3 unidades: só esses dias ficam sem stock.
        $this->maintenance(['quantity' => 3, 'status' => 'scheduled', 'started_at' => '2026-12-20 09:00:00', 'expected_end_at' => '2026-12-21 18:00:00']);
        $booked = $catalogo->fullyBookedDates($this->fog);
        $this->assertContains('2026-12-20', $booked);
        $this->assertContains('2026-12-21', $booked);
        $this->assertNotContains('2026-12-22', $booked);
        $this->assertNotContains('2026-12-19', $booked);

        // Previsão já passou e continua por concluir: bloqueia até hoje, mas não os dias seguintes.
        Maintenance::query()->delete();
        $this->maintenance(['quantity' => 3, 'started_at' => '2026-12-05 09:00:00', 'expected_end_at' => '2026-12-08 18:00:00']);
        $booked = $catalogo->fullyBookedDates($this->fog);
        $this->assertContains('2026-12-12', $booked);
        $this->assertNotContains('2026-12-13', $booked);
        $this->assertSame(0, (int) $catalogo->inventory()->firstWhere('id', $this->fog->id)->available_quantity);
    }

    public function test_corrective_maintenance_from_a_return_is_linked_to_the_damaged_item(): void
    {
        $item = $this->damagedItem();
        $m = app(ManutencaoService::class)->openCorrective($this->admin->id, $this->fog->id, 1, 'Avaria', $item->id);

        $this->assertSame($item->id, (int) $m->fresh()->devolution_item_id);
        $this->actingAs($this->admin)->getJson('/api/v1/manutencoes')->assertJsonPath('metrics.unresolved_breakdowns', 1);

        $this->actingAs($this->admin)->postJson("/api/v1/manutencoes/{$m->id}/concluir")->assertOk();
        $this->actingAs($this->admin)->getJson('/api/v1/manutencoes')->assertJsonPath('metrics.unresolved_breakdowns', 0);
    }
}
