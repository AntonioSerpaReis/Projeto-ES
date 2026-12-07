<?php

namespace Tests\Feature\Equipamentos;

use App\Models\Category;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Admin · Disponibilidade (/admin/disponibilidade → Admin/Disponibilidade), com os filtros no URL.
 */
class DisponibilidadePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_the_filters_and_the_first_equipment_by_default(): void
    {
        $som = Category::factory()->create(['name' => 'Som']);
        $luz = Category::factory()->create(['name' => 'Iluminação']);
        $coluna = Equipment::factory()->create(['name' => 'Coluna', 'category_id' => $som->id, 'stock_total' => 6]);
        $moving = Equipment::factory()->create(['name' => 'Moving Head', 'category_id' => $luz->id]);
        Equipment::factory()->create(['name' => 'Antiga', 'category_id' => $som->id, 'is_active' => false]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/disponibilidade')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Disponibilidade')
                ->has('categories', 2)
                ->has('equipment', 3)
                ->where('equipment.0.name', 'Coluna') // ativos primeiro, por nome
                ->where('equipment.2.is_active', false)
                ->where('filters', ['categoria' => null, 'equipamento' => $coluna->id]));

        // Filtrar por categoria escolhe o 1.º equipamento dessa categoria; um equipamento de outra categoria é ignorado.
        $this->actingAs($admin)->get("/admin/disponibilidade?categoria={$luz->id}&equipamento={$coluna->id}")
            ->assertInertia(fn (Assert $page) => $page->where('filters', ['categoria' => $luz->id, 'equipamento' => $moving->id]));
    }

    public function test_only_the_admin_gets_in(): void
    {
        $this->get('/admin/disponibilidade')->assertRedirect();
        $this->actingAs(User::factory()->create())->get('/admin/disponibilidade')->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->get('/admin/disponibilidade')->assertForbidden();
    }
}
