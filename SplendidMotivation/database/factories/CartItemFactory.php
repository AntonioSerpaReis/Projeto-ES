<?php

namespace Database\Factories;

use App\Models\CartItem;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CartItem>
 */
class CartItemFactory extends Factory
{
    protected $model = CartItem::class;

    public function definition(): array
    {
        $startDate = now()->addDays(fake()->numberBetween(1, 15))->toDateString();
        $endDate = now()->addDays(fake()->numberBetween(16, 25))->toDateString();

        return [
            'user_id' => User::factory(),
            'equipment_id' => Equipment::factory(),
            'quantity' => fake()->numberBetween(1, 3),
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }
}
