<?php

namespace Tests\Feature\Equipamentos;

use App\Models\Category;
use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET/POST /api/v1/catalogo e GET/PUT/DELETE /api/v1/catalogo/{id} (equipamentosopenapi_1.yaml).
 */
class CatalogoApiTest extends TestCase
{
    use RefreshDatabase;

    private Category $som;

    protected function setUp(): void
    {
        parent::setUp();

        $this->som = Category::factory()->create(['name' => 'Som', 'slug' => 'som']);
    }

    private function reserve(Equipment $equipment, int $quantity, string $start, string $end, string $status = 'confirmed', array $extra = []): void
    {
        $reservation = Reservation::factory()->create(['status' => $status] + $extra + ($status === 'pending' ? [] : ['expires_at' => null]));
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id,
            'equipment_id' => $equipment->id,
            'quantity' => $quantity,
            'start_date' => $start,
            'end_date' => $end,
        ]);
    }

    // ---------- GET /catalogo ----------

    public function test_lists_active_equipment_of_visible_categories_with_contract_shape(): void
    {
        Equipment::factory()->count(2)->for($this->som)->create();
        Equipment::factory()->for($this->som)->create(['is_active' => false]);
        Equipment::factory()->for(Category::factory()->create(['is_visible' => false]))->create();

        $this->getJson('/api/v1/catalogo')
            ->assertOk()
            ->assertJsonPath('total_found', 2)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 1)
            ->assertJsonCount(2, 'items')
            ->assertJsonStructure(['items' => [[
                'id', 'category_id', 'category' => ['id', 'name', 'slug', 'description', 'is_visible', 'created_at', 'updated_at'],
                'name', 'slug', 'image_url', 'description', 'daily_rate', 'stock_total', 'security_deposit',
                'is_active', 'reference', 'dimensions', 'weight', 'specs', 'created_at', 'updated_at',
            ]]])
            ->assertJsonMissingPath('items.0.available_quantity');
    }

    public function test_filters_by_one_or_more_categories(): void
    {
        $luz = Category::factory()->create(['slug' => 'iluminacao']);
        $led = Category::factory()->create(['slug' => 'led-wall']);
        Equipment::factory()->for($this->som)->create();
        Equipment::factory()->for($luz)->create();
        Equipment::factory()->for($led)->create();

        $this->getJson('/api/v1/catalogo?category=som')->assertJsonPath('total_found', 1);
        $this->getJson('/api/v1/catalogo?category=som&category=iluminacao')->assertJsonPath('total_found', 2);
        $this->getJson('/api/v1/catalogo?category[]=som&category[]=led-wall')->assertJsonPath('total_found', 2);
    }

    public function test_filters_by_price_and_search_and_sorts(): void
    {
        Equipment::factory()->for($this->som)->create(['name' => 'Coluna Line Array', 'daily_rate' => 120, 'reference' => 'REF LA-1']);
        Equipment::factory()->for($this->som)->create(['name' => 'Mesa de Mistura', 'daily_rate' => 95, 'reference' => 'REF MX-1']);
        Equipment::factory()->for($this->som)->create(['name' => 'Painel LED', 'daily_rate' => 450, 'reference' => 'REF LED-1']);

        $this->getJson('/api/v1/catalogo?max_price=120')->assertJsonPath('total_found', 2);
        $this->getJson('/api/v1/catalogo?search=mistura')->assertJsonPath('items.0.name', 'Mesa de Mistura');
        $this->getJson('/api/v1/catalogo?search=LED-1')->assertJsonPath('total_found', 1);
        $this->getJson('/api/v1/catalogo?search=100%25')->assertJsonPath('total_found', 0);

        $this->getJson('/api/v1/catalogo?sort_by=price_asc')->assertJsonPath('items.0.daily_rate', 95);
        $this->getJson('/api/v1/catalogo?sort_by=price_desc')->assertJsonPath('items.0.daily_rate', 450);
    }

    public function test_most_popular_orders_by_reservations(): void
    {
        $a = Equipment::factory()->for($this->som)->create(['name' => 'A']);
        $b = Equipment::factory()->for($this->som)->create(['name' => 'B']);
        $this->reserve($b, 1, '2026-01-01', '2026-01-02', 'completed');
        $this->reserve($b, 1, '2026-02-01', '2026-02-02', 'completed');
        $this->reserve($a, 1, '2026-03-01', '2026-03-02', 'cancelled');

        $this->getJson('/api/v1/catalogo')
            ->assertJsonPath('items.0.id', $b->id)
            ->assertJsonPath('items.1.id', $a->id);
    }

    public function test_paginates(): void
    {
        Equipment::factory()->count(5)->for($this->som)->create();

        $this->getJson('/api/v1/catalogo?per_page=2&page=3')
            ->assertJsonPath('total_found', 5)
            ->assertJsonPath('current_page', 3)
            ->assertJsonPath('last_page', 3)
            ->assertJsonCount(1, 'items');
    }

    public function test_available_quantity_discounts_reservations_and_maintenance_in_the_period(): void
    {
        $coluna = Equipment::factory()->for($this->som)->create(['stock_total' => 6]);

        $this->reserve($coluna, 2, '2026-12-10', '2026-12-12');              // termina no 1.º dia pedido (inclusivo)
        $this->reserve($coluna, 1, '2026-12-14', '2026-12-20', 'pending');    // bloqueio de checkout ativo
        $this->reserve($coluna, 3, '2026-12-13', '2026-12-13', 'pending', ['expires_at' => now()->subMinute()]); // expirada
        $this->reserve($coluna, 3, '2026-12-13', '2026-12-13', 'cancelled');
        $this->reserve($coluna, 3, '2026-12-16', '2026-12-18');               // fora do período
        Maintenance::factory()->create([
            'equipment_id' => $coluna->id, 'quantity' => 1, 'status' => 'in_progress',
            'started_at' => '2026-12-01 09:00:00', 'completed_at' => null,
        ]);
        Maintenance::factory()->create([
            'equipment_id' => $coluna->id, 'quantity' => 2, 'status' => 'completed',
            'started_at' => '2026-12-01 09:00:00', 'completed_at' => '2026-12-02 18:00:00',
        ]);

        // 6 − 2 (reserva até dia 12) − 1 (pending ativo) − 1 (manutenção) = 2
        $this->getJson('/api/v1/catalogo?start_date=2026-12-12&end_date=2026-12-15')
            ->assertOk()
            ->assertJsonPath('items.0.available_quantity', 2);

        $this->getJson("/api/v1/catalogo/{$coluna->id}?start_date=2026-12-12&end_date=2026-12-15")
            ->assertOk()
            ->assertJsonPath('available_quantity', 2);
    }

    public function test_available_only_hides_equipment_without_free_units(): void
    {
        $esgotado = Equipment::factory()->for($this->som)->create(['stock_total' => 1]);
        Equipment::factory()->for($this->som)->create(['stock_total' => 1]);
        $this->reserve($esgotado, 1, '2026-12-12', '2026-12-15');

        $this->getJson('/api/v1/catalogo?start_date=2026-12-14&end_date=2026-12-16&available_only=true')
            ->assertJsonPath('total_found', 1);
        $this->getJson('/api/v1/catalogo?start_date=2026-12-14&end_date=2026-12-16&available_only=false')
            ->assertJsonPath('total_found', 2);
    }

    public function test_invalid_query_returns_400(): void
    {
        $this->getJson('/api/v1/catalogo?start_date=2026-12-15&end_date=2026-12-12')->assertStatus(400)->assertJsonStructure(['message', 'errors' => ['end_date']]);
        $this->getJson('/api/v1/catalogo?start_date=2026-12-15')->assertStatus(400);
        $this->getJson('/api/v1/catalogo?sort_by=nome')->assertStatus(400);
        $this->getJson('/api/v1/catalogo?per_page=101')->assertStatus(400);
        $this->getJson('/api/v1/catalogo?max_price=-1')->assertStatus(400);
    }

    // ---------- GET /catalogo/{id} ----------

    public function test_show_returns_equipment_with_category_and_specs(): void
    {
        $coluna = Equipment::factory()->for($this->som)->create(['specs' => ['potencia' => '2000W']]);

        $this->getJson("/api/v1/catalogo/{$coluna->id}")
            ->assertOk()
            ->assertJsonPath('id', $coluna->id)
            ->assertJsonPath('category.slug', 'som')
            ->assertJsonPath('specs.potencia', '2000W')
            ->assertJsonMissingPath('data');
    }

    public function test_specs_keep_the_order_set_by_the_admin(): void
    {
        $specs = ['Tipo' => 'Ativa', 'Vias' => '2 vias', 'Conectividade' => 'Bluetooth', 'SPL máximo' => '130 dB'];
        $coluna = Equipment::factory()->for($this->som)->create(['specs' => $specs]);

        $response = $this->getJson("/api/v1/catalogo/{$coluna->id}")->assertOk();

        $this->assertSame(array_keys($specs), array_keys($response->json('specs')));
    }

    public function test_show_hides_inactive_and_unknown_equipment(): void
    {
        $inativo = Equipment::factory()->for($this->som)->create(['is_active' => false]);

        $this->getJson("/api/v1/catalogo/{$inativo->id}")->assertNotFound()->assertJsonPath('message', 'Equipamento não encontrado.');
        $this->getJson('/api/v1/catalogo/999999')->assertNotFound();
    }

    public function test_show_invalid_period_returns_400(): void
    {
        $coluna = Equipment::factory()->for($this->som)->create();

        $this->getJson("/api/v1/catalogo/{$coluna->id}?start_date=amanha&end_date=2026-12-12")->assertStatus(400);
    }

    // ---------- POST /catalogo ----------

    public function test_admin_creates_equipment_with_defaults_and_slug(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->postJson('/api/v1/catalogo', [
            'category_id' => $this->som->id,
            'name' => 'Coluna Line Array 2000W',
            'daily_rate' => 120,
        ])
            ->assertCreated()
            ->assertJsonPath('slug', 'coluna-line-array-2000w')
            ->assertJsonPath('stock_total', 1)
            ->assertJsonPath('security_deposit', 0)
            ->assertJsonPath('is_active', true)
            ->assertJsonPath('category.name', 'Som');

        // mesmo nome → slug único
        $this->actingAs($admin)->postJson('/api/v1/catalogo', [
            'category_id' => $this->som->id, 'name' => 'Coluna Line Array 2000W', 'daily_rate' => 100,
        ])->assertCreated()->assertJsonPath('slug', 'coluna-line-array-2000w-2');
    }

    public function test_create_validates_input(): void
    {
        Equipment::factory()->for($this->som)->create(['reference' => 'REF-1', 'slug' => 'ja-existe']);

        $this->actingAs(User::factory()->admin()->create())->postJson('/api/v1/catalogo', [
            'category_id' => 999999,
            'daily_rate' => -1,
            'reference' => 'REF-1',
            'slug' => 'ja-existe',
            'image_url' => 'nao-e-url',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id', 'name', 'daily_rate', 'reference', 'slug', 'image_url']);
    }

    public function test_writes_require_authentication(): void
    {
        $coluna = Equipment::factory()->for($this->som)->create();

        $this->postJson('/api/v1/catalogo', [], ['Authorization' => 'Bearer invalido'])->assertUnauthorized();
        $this->putJson("/api/v1/catalogo/{$coluna->id}", [], ['Authorization' => 'Bearer invalido'])->assertUnauthorized();
        $this->deleteJson("/api/v1/catalogo/{$coluna->id}", [], ['Authorization' => 'Bearer invalido'])->assertUnauthorized();
    }

    public function test_writes_are_forbidden_for_clients_and_staff(): void
    {
        $coluna = Equipment::factory()->for($this->som)->create();

        foreach ([User::factory()->create(), User::factory()->staff()->create()] as $user) {
            $this->actingAs($user)->postJson('/api/v1/catalogo', ['name' => 'X'])->assertForbidden();
            $this->actingAs($user)->putJson("/api/v1/catalogo/{$coluna->id}", ['name' => 'X'])->assertForbidden();
            $this->actingAs($user)->deleteJson("/api/v1/catalogo/{$coluna->id}")->assertForbidden();
        }

        $this->assertTrue($coluna->fresh()->is_active);
    }

    // ---------- PUT /catalogo/{id} ----------

    public function test_admin_updates_only_sent_fields_and_moves_category(): void
    {
        $luz = Category::factory()->create(['name' => 'Iluminação']);
        $coluna = Equipment::factory()->for($this->som)->create(['name' => 'Coluna', 'daily_rate' => 100]);

        $this->actingAs(User::factory()->admin()->create())
            ->putJson("/api/v1/catalogo/{$coluna->id}", ['daily_rate' => 130.5, 'category_id' => $luz->id])
            ->assertOk()
            ->assertJsonPath('name', 'Coluna')
            ->assertJsonPath('daily_rate', 130.5)
            ->assertJsonPath('category.name', 'Iluminação');
    }

    public function test_admin_can_update_inactive_equipment_and_keep_own_reference(): void
    {
        $coluna = Equipment::factory()->for($this->som)->create(['is_active' => false, 'reference' => 'REF-1']);

        $this->actingAs(User::factory()->admin()->create())
            ->putJson("/api/v1/catalogo/{$coluna->id}", ['reference' => 'REF-1', 'is_active' => true])
            ->assertOk()
            ->assertJsonPath('is_active', true);
    }

    public function test_update_validates_and_404(): void
    {
        $admin = User::factory()->admin()->create();
        $coluna = Equipment::factory()->for($this->som)->create();

        $this->actingAs($admin)->putJson("/api/v1/catalogo/{$coluna->id}", ['stock_total' => -2, 'name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stock_total', 'name']);
        $this->actingAs($admin)->putJson('/api/v1/catalogo/999999', ['name' => 'X'])->assertNotFound();
    }

    // ---------- DELETE /catalogo/{id} ----------

    public function test_admin_deactivates_equipment_keeping_history(): void
    {
        $coluna = Equipment::factory()->for($this->som)->create();
        $this->reserve($coluna, 1, '2026-01-01', '2026-01-03', 'completed');

        $this->actingAs(User::factory()->admin()->create())
            ->deleteJson("/api/v1/catalogo/{$coluna->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Equipamento desativado com sucesso.');

        $this->assertDatabaseHas('equipment', ['id' => $coluna->id, 'is_active' => false]);
        $this->assertDatabaseCount('reservation_items', 1);
        $this->getJson("/api/v1/catalogo/{$coluna->id}")->assertNotFound();
    }

    public function test_delete_unknown_equipment_is_404(): void
    {
        $this->actingAs(User::factory()->admin()->create())->deleteJson('/api/v1/catalogo/999999')->assertNotFound();
    }
}
