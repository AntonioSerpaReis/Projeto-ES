<?php

namespace Database\Factories;

use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Maintenance>
 */
class MaintenanceFactory extends Factory
{
    protected $model = Maintenance::class;

    public function definition(): array
    {
        $status = fake()->randomElement(['scheduled', 'in_progress', 'completed']);
        $startedAt = now()->subDays(fake()->numberBetween(1, 10));

        return [
            'staff_id' => User::factory()->staff(),
            'equipment_id' => Equipment::factory(),
            'quantity' => fake()->numberBetween(1, 3),
            'type' => fake()->randomElement(['preventive', 'corrective']),
            'description' => fake()->sentence(),
            'status' => $status,
            'started_at' => $startedAt,
            'completed_at' => $status === 'completed' ? now() : null,
        ];
    }
}
