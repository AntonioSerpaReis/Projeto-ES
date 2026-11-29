<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'auth0_id' => 'auth0|'.fake()->unique()->regexify('[a-f0-9]{24}'),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'role' => 'user',
            'nif' => fake()->unique()->numerify('#########'),
            'billing_name' => null,
            'address' => fake()->streetAddress(),
            'phone' => fake()->unique()->numerify('9########'),
            'avatar_url' => null,
            'postal_code' => fake()->postcode(),
            'city' => fake()->city(),
            'country' => 'Portugal',
            'notify_reservations' => true,
            'notify_reminders' => true,
            'notify_promotions' => fake()->boolean(30),
            'terms_accepted_at' => now(),
            'email_verified_at' => now(),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'admin',
        ]);
    }

    public function staff(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'staff',
        ]);
    }
}
