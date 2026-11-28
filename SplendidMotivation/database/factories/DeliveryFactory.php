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
            'is_delivered' => $delivered,
            'address' => fake()->streetAddress(),
            'postal_code' => fake()->postcode(),
            'city' => fake()->city(),
            'latitude' => fake()->randomFloat(2, 36.9, 42.1),
            'longitude' => fake()->randomFloat(2, -9.5, -6.2),
            'scheduled_at' => now()->addDays(fake()->numberBetween(1, 10)),
            'completed_at' => $delivered ? now() : null,
            'delivery_fee' => fake()->randomFloat(2, 5, 60),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}