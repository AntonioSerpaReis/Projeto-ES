<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => fake()->randomElement(['user', 'user', 'user', 'staff', 'admin']),
            'nif' => fake()->unique()->numerify('#########'),
            'address' => fake()->streetAddress(),
            'phone' => fake()->unique()->numerify('9########'),
            'avatar_url' => null,
            'postal_code' => fake()->postcode(),
            'city' => fake()->city(),
            'country' => 'Portugal',
            'notify_reservations' => true,
            'notify_reminders' => true,
            'notify_promotions' => fake()->boolean(30),
            'password_reset_tokens' => null,
            'email_verified_at' => now(),
            'remember_token' => false,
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