<?php

namespace Database\Factories;

use App\Models\Devolution;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Devolution>
 */
class DevolutionFactory extends Factory
{
    protected $model = Devolution::class;

    public function definition(): array
    {
        $damageFee = fake()->optional(0.3)->randomFloat(2, 15, 300);
        $lateFee = fake()->optional(0.25)->randomFloat(2, 10, 120) ?? 0.00;
        $retained = $damageFee !== null ? $damageFee : 0.00;

        return [
            'staff_id' => User::factory()->staff(),
            'rental_id' => Rental::factory(),
            'returned_at' => now(),
            'late_fee' => $lateFee,
            'deposit_returned' => $retained === 0.00,
            'damage_fee' => $damageFee,
            'deposit_retained_amount' => $retained,
        ];
    }
}
