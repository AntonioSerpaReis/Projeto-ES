<?php

namespace Database\Factories;

use App\Models\Delivery;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Delivery>
 */
class DeliveryFactory extends Factory
{
    protected $model = Delivery::class;

    public function definition(): array
    {
        $delivered = fake()->boolean(50);

        return [
            'reservations_id' => Reservation::factory(),
            'staff_id' => User::factory()->staff(),
            'type' => 'delivery',
            'is_delivered' => $delivered,
            'address' => fake()->streetAddress(),
            'postal_code' => fake()->numerify('95##-###'),
            'city' => fake()->randomElement(['Ponta Delgada', 'Ribeira Grande', 'Lagoa', 'Vila Franca do Campo']),
            'latitude' => fake()->randomFloat(7, 37.70, 37.86),
            'longitude' => fake()->randomFloat(7, -25.85, -25.15),
            'scheduled_at' => now()->addDays(fake()->numberBetween(1, 10)),
            'completed_at' => $delivered ? now() : null,
            'delivery_fee' => fake()->randomFloat(2, 5, 60),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
