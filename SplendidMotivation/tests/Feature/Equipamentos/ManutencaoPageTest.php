<?php

namespace Tests\Feature\Equipamentos;

use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Admin · Manutenção (ecrã 22): dados reais, filtros e acesso só do Admin. */
class ManutencaoPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_real_maintenances_with_stats_and_filters(): void
    {
        config(['app.display_timezone' => 'Atlantic/Azores']);
        $this->travelTo(Carbon::parse('2026-12-12 10:00', 'Atlantic/Azores'));
        $admin = User::factory()->admin()->create();
        $fog = Equipment::factory()->create(['name' => 'Máquina de Fumo 1500W', 'stock_total' => 4]);
        Equipment::factory()->create(['name' => 'Inativo', 'is_active' => false]);

        $open = Maintenance::factory()->create(['equipment_id' => $fog->id, 'quantity' => 2, 'type' => 'corrective', 'description' => 'Avaria na bomba', 'status' => 'in_progress',
            'started_at' => Carbon::parse('2026-12-06 09:00', 'Atlantic/Azores')->utc(), 'expected_end_at' => Carbon::parse('2026-12-14 18:00', 'Atlantic/Azores')->utc(), 'completed_at' => null]);
        Maintenance::factory()->create(['equipment_id' => $fog->id, 'quantity' => 1, 'type' => 'preventive', 'description' => 'Revisão', 'status' => 'completed',
            'started_at' => now()->subDays(3), 'completed_at' => now()->subDay(), 'cost' => 1240]);

        $this->actingAs($admin)->get('/admin/manutencao')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Manutencao')
                ->where('stats.0.value', '2')
                ->where('stats.3.value', '€1.240')
                ->has('items', 2)
                ->where('items.0.id', $open->id)
                ->where('items.0.equipment', 'Máquina de Fumo 1500W')
                ->where('items.0.unit', '2 unidades')
                ->where('items.0.type', 'Corretiva')
                ->where('items.0.start', '06 dez')
                ->where('items.0.due', '14 dez')
                ->where('items.0.status', 'in_progress')
                ->where('items.0.status_label', 'Em curso')
                ->has('equipment', 1)
                ->has('statuses', 3));

        $this->actingAs($admin)->get('/admin/manutencao?status=completed')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('items', 1)->where('filters.status', 'completed')->where('items.0.status_label', 'Concluída'));
    }

    /** Sem sessão → login: coberto em AdminPagesTest::test_guest_is_redirected_to_login. */
    public function test_only_admin(): void
    {
        $this->actingAs(User::factory()->staff()->create())->get('/admin/manutencao')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/manutencao')->assertForbidden();
    }
}
