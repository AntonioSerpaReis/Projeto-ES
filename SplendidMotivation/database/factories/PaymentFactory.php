<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        $method = fake()->randomElement(['mbway', 'reference', 'credit_card']);

        return [
            'reservations_id' => Reservation::factory(),
            'type' => fake()->randomElement(['payment', 'deposit', 'refund']),
            'amount' => fake()->randomFloat(2, 10, 1000),
            'status' => fake()->randomElement(['pending', 'completed', 'failed', 'refunded']),
            'payment_method' => $method,
            'transaction_reference' => match ($method) {
                'reference' => fake()->numerify('### ### ###'),
                'mbway' => 'MBW-'.fake()->numerify('########'),
                default => 'TXN-'.strtoupper(fake()->bothify('##########')),
            },
        ];
    }
}
