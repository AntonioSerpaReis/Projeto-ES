<?php

namespace Tests\Feature\Equipamentos;

use App\Models\Category;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_renders_for_guests_with_categories_and_featured(): void
    {
        $som = Category::factory()->create(['name' => 'Som']);
        Equipment::factory()->count(2)->for($som)->create();
        Equipment::factory()->for($som)->create(['is_active' => false]);
        Category::factory()->create(['is_visible' => false]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Publico/Home')
                ->has('categories', 1)
                ->where('categories.0.name', 'Som')
                ->where('categories.0.equipment_count', 2)
                ->has('featured', 2)
                ->has('featured.0', fn (Assert $item) => $item
                    ->hasAll(['id', 'slug', 'name', 'category', 'summary', 'daily_rate', 'image_url'])
                    ->where('category', 'Som')));
    }

    public function test_home_limits_to_four_categories_and_three_featured(): void
    {
        Category::factory()->count(5)->create()->each(
            fn ($category) => Equipment::factory()->for($category)->create()
        );

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->has('categories', 4)
            ->has('featured', 3));
    }

    public function test_home_works_with_empty_catalog(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('categories', 0)
            ->has('featured', 0));
    }

    public function test_home_renders_for_authenticated_users(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Publico/Home'));
    }
}
