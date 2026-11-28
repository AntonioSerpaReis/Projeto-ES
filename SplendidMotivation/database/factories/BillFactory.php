<?php

namespace Database\Factories;

use App\Models\Bill;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bill>
 */
class BillFactory extends Factory
{
    protected $model = Bill::class;

    public function definition(): array
    {
        $subtotal = fake()->randomFloat(2, 20, 1000);
        $taxRate = 23.00;
        $taxAmount = round($subtotal * ($taxRate / 100), 2);
        $totalAmount = round($subtotal + $taxAmount, 2);

        return [
            'reservations_id' => Reservation::factory(),
            'invoice_number' => 'FT '.now()->year.'/'.fake()->unique()->numberBetween(1000, 999999),
            'status' => fake()->randomElement(['issued', 'paid', 'cancelled']),
            'subtotal' => $subtotal,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'issued_at' => now(),
        ];
    }
}
