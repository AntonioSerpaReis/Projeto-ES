<?php

namespace Database\Factories;

use App\Models\Equipment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReservationItem>
 */
class ReservationItemFactory extends Factory
{
    protected $model = ReservationItem::class;

    public function definition(): array
    {
        $startDate = now()->addDays(fake()->numberBetween(1, 15))->toDateString();
        $endDate = now()->addDays(fake()->numberBetween(16, 25))->toDateString();

        return [
            'reservation_id' => Reservation::factory(),
            'equipment_id' => Equipment::factory(),
            'quantity' => fake()->numberBetween(1, 4),
            'price_per_day' => fake()->randomFloat(2, 10, 200),
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }
}
