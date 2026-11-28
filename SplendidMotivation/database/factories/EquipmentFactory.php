<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Equipment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Equipment>
 */
class EquipmentFactory extends Factory
{
    protected $model = Equipment::class;

    public function definition(): array
    {
        $name = ucfirst(fake()->words(3, true));

        return [
            'category_id' => Category::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 9999),
            'image_url' => null,
            'description' => fake()->paragraph(),
            'daily_rate' => fake()->randomFloat(2, 10, 250),
            'stock_total' => fake()->numberBetween(1, 20),
            'security_deposit' => fake()->randomFloat(2, 0, 500),
            'is_active' => true,
            'reference' => strtoupper(fake()->unique()->bothify('EQ-####-??')),
            'dimensions' => fake()->numberBetween(20, 200).'x'.fake()->numberBetween(20, 200).'x'.fake()->numberBetween(10, 150).' cm',
            'weight' => fake()->randomFloat(2, 0.5, 120),
            'specs' => [
                'marca' => fake()->company(),
                'modelo' => strtoupper(fake()->bothify('MD-###')),
            ],
        ];
    }
}
