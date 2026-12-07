<?php

namespace Tests\Feature\Relatorios;

use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Páginas Dashboard e Relatórios financeiros: dados reais, filtros e opções. */
class RelatoriosPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_receive_the_report_filters_and_options(): void
    {
        config(['app.display_timezone' => 'Atlantic/Azores']);
        $this->travelTo(Carbon::parse('2026-12-06 10:00', 'Atlantic/Azores'));
        $admin = User::factory()->admin()->create();
        $led = Equipment::factory()->create(['name' => 'Painel LED']);

        $this->actingAs($admin)->get('/admin')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard')
                ->where('filters.period', '6_months')
                ->where('filters.equipment_id', null)
                ->where('report.period.label', 'Últimos 6 meses')
                ->has('report.monthly_reservations', 6)
                ->has('periods', 7)
                ->where('equipment.0.name', 'Painel LED')
                ->where('today', '2026-12-06'));

        $this->actingAs($admin)->get("/admin/relatorios?period=custom&from=2026-11-01&to=2026-11-30&equipment_id={$led->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Relatorios')
                ->where('filters.period', 'custom')
                ->where('filters.from', '2026-11-01')
                ->where('filters.equipment_id', $led->id)
                ->where('report.equipment.name', 'Painel LED')
                ->has('report.kpis.maintenance_losses'));

        // filtros inválidos na página: volta atrás com o erro
        $this->actingAs($admin)->from('/admin/relatorios')->get('/admin/relatorios?period=custom')
            ->assertRedirect('/admin/relatorios')
            ->assertSessionHasErrors(['from', 'to']);
    }
}
