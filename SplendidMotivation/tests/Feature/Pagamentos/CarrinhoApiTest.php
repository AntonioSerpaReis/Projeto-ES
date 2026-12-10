<?php

namespace Tests\Feature\Pagamentos;

use App\Models\CartItem;
use App\Models\Category;
use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /api/v1/carrinho e /api/v1/carrinho/{id} (pagamentosopenapi_1.yaml).
 */
class CarrinhoApiTest extends TestCase
{
    use RefreshDatabase;

    private const ITEM_FIELDS = [
        'id', 'user_id', 'equipment_id', 'equipment_name', 'quantity', 'daily_rate', 'security_deposit',
        'start_date', 'end_date', 'created_at', 'updated_at',
    ];

    private const SUMMARY_FIELDS = ['subtotal', 'delivery_fee', 'deposit_amount', 'tax_rate', 'vat_amount', 'total_amount'];

    private function equipment(array $attributes = []): Equipment
    {
        return Equipment::factory()->create(array_merge([
            'name' => 'Coluna Line Array 2000W',
            'daily_rate' => 100,
            'security_deposit' => 50,
            'stock_total' => 3,
            'is_active' => true,
        ], $attributes));
    }

    private function day(int $offset): string
    {
        return now()->addDays($offset)->toDateString();
    }

    private function reserve(Equipment $equipment, int $quantity, int $from, int $to, string $status = 'confirmed'): void
    {
        $reservation = Reservation::factory()->create(['status' => $status, 'expires_at' => null]);
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id,
            'equipment_id' => $equipment->id,
            'quantity' => $quantity,
            'start_date' => $this->day($from),
            'end_date' => $this->day($to),
        ]);
    }

    // ---------- GET /carrinho ----------

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/carrinho')->assertUnauthorized();
        $this->postJson('/api/v1/carrinho', [])->assertUnauthorized();
        $this->patchJson('/api/v1/carrinho/1', [])->assertUnauthorized();
        $this->deleteJson('/api/v1/carrinho/1')->assertUnauthorized();
    }

    public function test_lists_own_items_with_server_side_totals(): void
    {
        $user = User::factory()->create();
        $equipment = $this->equipment();
        CartItem::factory()->create([
            'user_id' => $user->id, 'equipment_id' => $equipment->id, 'quantity' => 2,
            'start_date' => $this->day(10), 'end_date' => $this->day(12), // 3 dias
        ]);
        CartItem::factory()->create(); // de outro utilizador

        $response = $this->actingAs($user)->getJson('/api/v1/carrinho')->assertOk();

        $response->assertJsonStructure(array_merge(['total_items', 'items' => [self::ITEM_FIELDS]], self::SUMMARY_FIELDS))
            ->assertJsonPath('total_items', 1)
            ->assertJsonPath('items.0.equipment_name', 'Coluna Line Array 2000W');

        // 100 € × 3 dias × 2 = 600; caução 50 × 2 = 100; IVA 23 % de 600 = 138; total 838
        $this->assertEquals(600.0, $response->json('subtotal'));
        $this->assertEquals(0.0, $response->json('delivery_fee'));
        $this->assertEquals(100.0, $response->json('deposit_amount'));
        $this->assertEquals(23.0, $response->json('tax_rate'));
        $this->assertEquals(138.0, $response->json('vat_amount'));
        $this->assertEquals(838.0, $response->json('total_amount'));
    }

    // ---------- POST /carrinho ----------

    public function test_adds_item_and_merges_same_dates(): void
    {
        $user = User::factory()->create();
        $equipment = $this->equipment();
        $payload = ['equipment_id' => $equipment->id, 'quantity' => 1, 'start_date' => $this->day(5), 'end_date' => $this->day(7)];

        $this->actingAs($user)->postJson('/api/v1/carrinho', $payload)
            ->assertCreated()
            ->assertJsonPath('message', 'Item adicionado ao carrinho.')
            ->assertJsonStructure(['message', 'cart_item' => self::ITEM_FIELDS])
            ->assertJsonPath('cart_item.quantity', 1);

        $this->actingAs($user)->postJson('/api/v1/carrinho', $payload)
            ->assertCreated()
            ->assertJsonPath('cart_item.quantity', 2);

        $this->assertSame(1, CartItem::query()->where('user_id', $user->id)->count());
    }

    public function test_rejects_quantity_above_free_stock(): void
    {
        $user = User::factory()->create();
        $equipment = $this->equipment(['stock_total' => 3]);
        $this->reserve($equipment, 2, 4, 8); // sobreposta: sobra 1

        $this->actingAs($user)->postJson('/api/v1/carrinho', [
            'equipment_id' => $equipment->id, 'quantity' => 2, 'start_date' => $this->day(5), 'end_date' => $this->day(6),
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity');

        $this->actingAs($user)->postJson('/api/v1/carrinho', [
            'equipment_id' => $equipment->id, 'quantity' => 1, 'start_date' => $this->day(5), 'end_date' => $this->day(6),
        ])->assertCreated();
    }

    public function test_last_day_of_a_reservation_is_occupied(): void
    {
        $user = User::factory()->create();
        $equipment = $this->equipment(['stock_total' => 1]);
        $this->reserve($equipment, 1, 2, 5);

        // Começa no dia em que a outra reserva acaba: conflito (intervalo inclusivo).
        $this->actingAs($user)->postJson('/api/v1/carrinho', [
            'equipment_id' => $equipment->id, 'start_date' => $this->day(5), 'end_date' => $this->day(6),
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity');

        $this->actingAs($user)->postJson('/api/v1/carrinho', [
            'equipment_id' => $equipment->id, 'start_date' => $this->day(6), 'end_date' => $this->day(7),
        ])->assertCreated();
    }

    public function test_maintenance_and_other_cart_lines_count_against_stock(): void
    {
        $user = User::factory()->create();
        $equipment = $this->equipment(['stock_total' => 2]);
        Maintenance::factory()->create([
            'equipment_id' => $equipment->id, 'quantity' => 1, 'status' => 'in_progress',
            'started_at' => now()->subDay(), 'completed_at' => null,
        ]);

        $this->actingAs($user)->postJson('/api/v1/carrinho', [
            'equipment_id' => $equipment->id, 'start_date' => $this->day(3), 'end_date' => $this->day(4),
        ])->assertCreated();

        // A única unidade livre já está noutra linha do carrinho com datas sobrepostas.
        $this->actingAs($user)->postJson('/api/v1/carrinho', [
            'equipment_id' => $equipment->id, 'start_date' => $this->day(4), 'end_date' => $this->day(5),
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity');
    }

    public function test_expired_checkout_holds_do_not_block_stock(): void
    {
        $user = User::factory()->create();
        $equipment = $this->equipment(['stock_total' => 1]);
        $reservation = Reservation::factory()->create(['status' => 'pending', 'expires_at' => now()->subMinute()]);
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id, 'equipment_id' => $equipment->id, 'quantity' => 1,
            'start_date' => $this->day(3), 'end_date' => $this->day(4),
        ]);

        $this->actingAs($user)->postJson('/api/v1/carrinho', [
            'equipment_id' => $equipment->id, 'start_date' => $this->day(3), 'end_date' => $this->day(4),
        ])->assertCreated();
    }

    public function test_rejects_unavailable_equipment(): void
    {
        $user = User::factory()->create();
        $inactive = $this->equipment(['is_active' => false]);
        $hidden = $this->equipment(['category_id' => Category::factory()->create(['is_visible' => false])->id]);

        foreach ([$inactive, $hidden] as $equipment) {
            $this->actingAs($user)->postJson('/api/v1/carrinho', [
                'equipment_id' => $equipment->id, 'start_date' => $this->day(3), 'end_date' => $this->day(4),
            ])->assertUnprocessable()->assertJsonValidationErrors('equipment_id');
        }
    }

    public function test_validates_payload(): void
    {
        $user = User::factory()->create();
        $equipment = $this->equipment();

        $this->actingAs($user)->postJson('/api/v1/carrinho', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['equipment_id', 'start_date', 'end_date']);

        $this->actingAs($user)->postJson('/api/v1/carrinho', [
            'equipment_id' => $equipment->id, 'quantity' => 0,
            'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->subDays(2)->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['quantity', 'start_date', 'end_date']);

        $this->actingAs($user)->postJson('/api/v1/carrinho', [
            'equipment_id' => 999999, 'start_date' => $this->day(1), 'end_date' => $this->day(2),
        ])->assertUnprocessable()->assertJsonValidationErrors('equipment_id');
    }

    // ---------- PATCH /carrinho/{id} ----------

    public function test_updates_quantity_and_dates(): void
    {
        $user = User::factory()->create();
        $equipment = $this->equipment();
        $item = CartItem::factory()->create([
            'user_id' => $user->id, 'equipment_id' => $equipment->id, 'quantity' => 1,
            'start_date' => $this->day(3), 'end_date' => $this->day(4),
        ]);

        $this->actingAs($user)->patchJson("/api/v1/carrinho/{$item->id}", ['quantity' => 3, 'end_date' => $this->day(6)])
            ->assertOk()
            ->assertJsonStructure(self::ITEM_FIELDS)
            ->assertJsonPath('quantity', 3)
            ->assertJsonPath('end_date', $this->day(6));

        $this->assertSame(3, $item->fresh()->quantity);
    }

    public function test_update_checks_stock(): void
    {
        $user = User::factory()->create();
        $equipment = $this->equipment(['stock_total' => 2]);
        $item = CartItem::factory()->create([
            'user_id' => $user->id, 'equipment_id' => $equipment->id, 'quantity' => 1,
            'start_date' => $this->day(3), 'end_date' => $this->day(4),
        ]);

        $this->actingAs($user)->patchJson("/api/v1/carrinho/{$item->id}", ['quantity' => 3])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $this->actingAs($user)->patchJson("/api/v1/carrinho/{$item->id}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');
    }

    public function test_cannot_touch_other_users_items(): void
    {
        $item = CartItem::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->patchJson("/api/v1/carrinho/{$item->id}", ['quantity' => 2])->assertNotFound();
        $this->actingAs($user)->deleteJson("/api/v1/carrinho/{$item->id}")->assertNotFound();
        $this->assertModelExists($item);
    }

    // ---------- DELETE /carrinho/{id} ----------

    public function test_removes_item(): void
    {
        $user = User::factory()->create();
        $item = CartItem::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->deleteJson("/api/v1/carrinho/{$item->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Item removido do carrinho com sucesso.');

        $this->assertModelMissing($item);
    }
}
