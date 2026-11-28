<?php

namespace Database\Factories;

use App\Models\Rental;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rental>
 */
class RentalFactory extends Factory
{
    protected $model = Rental::class;

    public function definition(): array
    {
        $docType = fake()->randomElement(['cc', 'passport']);

        return [
            'staff_id' => User::factory()->staff(),
            'reservation_id' => Reservation::factory(),
            'picked_up_at' => now()->subDays(fake()->numberBetween(0, 5)),
            'status' => fake()->randomElement(['active', 'returned', 'overdue']),
            'id_document_type' => $docType,
            'id_document_number' => $docType === 'cc'
                ? fake()->numerify('######## # ??#')
                : strtoupper(fake()->bothify('??######')),
            'pickup_notes' => fake()->optional()->sentence(),
        ];
    }
}
