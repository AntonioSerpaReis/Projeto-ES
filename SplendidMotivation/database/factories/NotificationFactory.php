<?php

namespace Database\Factories;

use App\Models\Notification;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    protected $model = Notification::class;

    public function definition(): array
    {
        return [
            'users_id' => User::factory(),
            'reservations_id' => fake()->boolean(70) ? Reservation::factory() : null,
            'type' => fake()->randomElement(['reservation', 'reminder', 'deposit', 'catalog', 'delivery', 'pickup']),
            'title' => ucfirst(fake()->words(4, true)),
            'message' => fake()->sentence(),
            'is_read' => fake()->boolean(40),
        ];
    }
}
