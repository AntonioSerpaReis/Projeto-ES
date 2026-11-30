<?php

namespace Tests\Feature\Equipamentos;

use App\Models\Category;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET/POST /api/v1/categorias e PUT/DELETE /api/v1/categorias/{id} (equipamentosopenapi_1.yaml).
 */
class CategoriasApiTest extends TestCase
{
    use RefreshDatabase;

    // ---------- GET /categorias ----------

    public function test_visitors_see_only_visible_categories_as_plain_array(): void
    {
        Category::factory()->create(['name' => 'Som']);
        Category::factory()->create(['name' => 'Oculta', 'is_visible' => false]);

        $this->getJson('/api/v1/categorias')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Som')
            ->assertJsonStructure([['id', 'name', 'slug', 'description', 'is_visible', 'created_at', 'updated_at']]);
    }

    public function test_clients_see_only_visible_and_admin_sees_all(): void
    {
        Category::factory()->create();
        Category::factory()->create(['is_visible' => false]);

        $this->actingAs(User::factory()->create())->getJson('/api/v1/categorias')->assertJsonCount(1);
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/v1/categorias')->assertJsonCount(2);
    }

    // ---------- POST /categorias ----------

    public function test_admin_creates_category_with_generated_slug(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->postJson('/api/v1/categorias', ['name' => 'Som profissional', 'description' => 'Colunas e mesas.'])
            ->assertCreated()
            ->assertJsonPath('slug', 'som-profissional')
            ->assertJsonPath('is_visible', true)
            ->assertJsonMissingPath('data');

        $this->assertDatabaseHas('categories', ['slug' => 'som-profissional']);
    }

    public function test_create_validates_name_and_unique_slug(): void
    {
        Category::factory()->create(['slug' => 'som']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->postJson('/api/v1/categorias', ['slug' => 'som'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'slug']);

        // sem slug, o mesmo nome gera um slug novo
        $this->actingAs($admin)->postJson('/api/v1/categorias', ['name' => 'Som'])
            ->assertCreated()
            ->assertJsonPath('slug', 'som-2');
    }

    // ---------- PUT /categorias/{id} ----------

    public function test_admin_updates_category(): void
    {
        $category = Category::factory()->create(['name' => 'Som', 'slug' => 'som']);

        $this->actingAs(User::factory()->admin()->create())
            ->putJson("/api/v1/categorias/{$category->id}", ['is_visible' => false, 'slug' => 'som'])
            ->assertOk()
            ->assertJsonPath('name', 'Som')
            ->assertJsonPath('is_visible', false);
    }

    public function test_update_validates_and_404(): void
    {
        Category::factory()->create(['slug' => 'luz']);
        $category = Category::factory()->create(['slug' => 'som']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->putJson("/api/v1/categorias/{$category->id}", ['slug' => 'luz'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
        $this->actingAs($admin)->putJson('/api/v1/categorias/999999', ['name' => 'X'])->assertNotFound();
    }

    // ---------- DELETE /categorias/{id} ----------

    public function test_admin_deletes_empty_category(): void
    {
        $category = Category::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->deleteJson("/api/v1/categorias/{$category->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Categoria eliminada com sucesso.');

        $this->assertModelMissing($category);
    }

    public function test_delete_category_with_equipment_is_409_even_if_inactive(): void
    {
        $category = Category::factory()->create();
        Equipment::factory()->for($category)->create(['is_active' => false]);

        $this->actingAs(User::factory()->admin()->create())
            ->deleteJson("/api/v1/categorias/{$category->id}")
            ->assertStatus(409);

        $this->assertModelExists($category);
    }

    public function test_delete_unknown_category_is_404(): void
    {
        $this->actingAs(User::factory()->admin()->create())->deleteJson('/api/v1/categorias/999999')->assertNotFound()->assertJsonPath('message', 'Categoria não encontrada.');
    }

    // ---------- Autenticação e papéis ----------

    public function test_writes_require_authentication(): void
    {
        $category = Category::factory()->create();
        $bearer = ['Authorization' => 'Bearer invalido'];

        $this->postJson('/api/v1/categorias', ['name' => 'X'], $bearer)->assertUnauthorized();
        $this->putJson("/api/v1/categorias/{$category->id}", ['name' => 'X'], $bearer)->assertUnauthorized();
        $this->deleteJson("/api/v1/categorias/{$category->id}", [], $bearer)->assertUnauthorized();
    }

    public function test_writes_are_forbidden_for_clients_and_staff(): void
    {
        $category = Category::factory()->create();

        foreach ([User::factory()->create(), User::factory()->staff()->create()] as $user) {
            $this->actingAs($user)->postJson('/api/v1/categorias', ['name' => 'X'])->assertForbidden();
            $this->actingAs($user)->putJson("/api/v1/categorias/{$category->id}", ['name' => 'X'])->assertForbidden();
            $this->actingAs($user)->deleteJson("/api/v1/categorias/{$category->id}")->assertForbidden();
        }

        $this->assertModelExists($category);
    }
}
