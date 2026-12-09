<?php

namespace Tests\Feature\Equipamentos;

use App\Models\Category;
use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\Reservation;
use App\Models\ReservationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogoPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogo_is_public_and_lists_first_page_from_database(): void
    {
        $som = Category::factory()->create(['name' => 'Som', 'slug' => 'som']);
        Category::factory()->create(['is_visible' => false]);
        Equipment::factory()->count(10)->for($som)->create();
        Equipment::factory()->for($som)->create(['is_active' => false]);

        $this->get('/catalogo')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Publico/Catalogo')
                ->has('categories', 1)
                ->where('categories.0.slug', 'som')
                ->where('catalog.total_found', 10)
                ->where('catalog.last_page', 2)
                ->has('catalog.items', 9)
                ->has('catalog.items.0', fn (Assert $item) => $item
                    ->hasAll(['id', 'name', 'slug', 'daily_rate', 'stock_total', 'specs', 'category'])
                    ->etc())
                ->where('initialCategories', []));
    }

    public function test_catalogo_filters_initial_page_by_categoria_query(): void
    {
        $som = Category::factory()->create(['slug' => 'som']);
        Equipment::factory()->for($som)->create();
        Equipment::factory()->for(Category::factory()->create(['slug' => 'luz']))->create();

        $this->get('/catalogo?categoria=som')->assertInertia(fn (Assert $page) => $page
            ->where('catalog.total_found', 1)
            ->where('initialCategories', ['som']));
    }

    public function test_detalhe_shows_equipment_availability_and_related(): void
    {
        $som = Category::factory()->create(['slug' => 'som']);
        $coluna = Equipment::factory()->for($som)->create([
            'slug' => 'coluna-line-array-2000w', 'stock_total' => 2,
            'specs' => ['Potência (RMS)' => '2000 W', 'Incluído' => ['Cabo XLR']],
        ]);
        Equipment::factory()->count(4)->for($som)->create();

        $day = now()->addDays(10)->toDateString();
        $reservation = Reservation::factory()->create(['status' => 'confirmed', 'expires_at' => null]);
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id, 'equipment_id' => $coluna->id, 'quantity' => 1,
            'start_date' => $day, 'end_date' => $day,
        ]);
        // Noutro dia só 1 das 2 unidades está reservada: continua disponível (1 livre).
        $partial = now()->addDays(20)->toDateString();
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id, 'equipment_id' => $coluna->id, 'quantity' => 1,
            'start_date' => $partial, 'end_date' => $partial,
        ]);
        Maintenance::factory()->create([
            'equipment_id' => $coluna->id, 'quantity' => 1, 'status' => 'scheduled',
            'started_at' => "{$day} 08:00:00", 'completed_at' => "{$day} 18:00:00",
        ]);
        $completed = Reservation::factory()->create(['status' => 'completed']);
        ReservationItem::factory()->create(['reservation_id' => $completed->id, 'equipment_id' => $coluna->id]);

        $this->get('/catalogo/coluna-line-array-2000w')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Publico/EquipamentoDetalhe')
                ->where('equipment.slug', 'coluna-line-array-2000w')
                ->where('equipment.category.slug', 'som')
                ->where('equipment.specs.Incluído', ['Cabo XLR'])
                ->where('equipment.rentals_count', 1)
                ->where('equipment.free_by_day', [$day => 0, $partial => 1])
                ->where('equipment.photos', [])
                ->has('related', 3));
    }

    public function test_detalhe_unknown_or_inactive_equipment_is_404(): void
    {
        Equipment::factory()->create(['slug' => 'desativado', 'is_active' => false]);

        $this->get('/catalogo/nao-existe')->assertNotFound();
        $this->get('/catalogo/desativado')->assertNotFound();
    }
}
