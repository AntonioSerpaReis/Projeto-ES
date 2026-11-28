<?php

namespace Database\Factories;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    protected $model = Reservation::class;

    public function definition(): array
    {
        $method = fake()->randomElement(['pickup', 'delivery']);
        $status = fake()->randomElement(['pending', 'confirmed', 'cancelled', 'completed']);

        return [
            'user_id' => User::factory(),
            'total_amount' => fake()->randomFloat(2, 25, 1500),
            'status' => $status,
            'delivery_method' => $method,
            'pickup_datetime' => now()->addDays(fake()->numberBetween(1, 20)),
            'delivery_address' => $method === 'delivery' ? fake()->address() : null,
            'expires_at' => $status === 'pending' ? now()->addMinutes(15) : null,
        ];
    }
}
