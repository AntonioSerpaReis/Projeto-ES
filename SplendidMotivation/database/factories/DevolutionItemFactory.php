<?php

namespace Database\Factories;

use App\Models\Devolution;
use App\Models\DevolutionItem;
use App\Models\Equipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DevolutionItem>
 */
class DevolutionItemFactory extends Factory
{
    protected $model = DevolutionItem::class;

    public function definition(): array
    {
        $damaged = fake()->boolean(25);

        return [
            'equipment_id' => Equipment::factory(),
            'devolutions_id' => Devolution::factory(),
            'condition_status' => $damaged ? 'damaged' : 'good',
            'quantity' => fake()->numberBetween(1, 3),
            'damage_type' => $damaged ? fake()->randomElement(['Risco profundo', 'Falta de peça', 'Mau funcionamento']) : null,
            'damage_notes' => $damaged ? fake()->sentence() : null,
            'severity' => $damaged ? fake()->randomElement(['low', 'medium', 'high']) : null,
            'damage_photo_url' => $damaged ? null : null,
        ];
    }
}