<?php

namespace Tests\Feature\Database;

use App\Models\Bill;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\Devolution;
use App\Models\DevolutionItem;
use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FactoriesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{class-string}>
     */
    public static function models(): array
    {
        return [
            'User' => [User::class],
            'Category' => [Category::class],
            'Equipment' => [Equipment::class],
            'CartItem' => [CartItem::class],
            'Reservation' => [Reservation::class],
            'ReservationItem' => [ReservationItem::class],
            'Rental' => [Rental::class],
            'Devolution' => [Devolution::class],
            'DevolutionItem' => [DevolutionItem::class],
            'Payment' => [Payment::class],
            'Maintenance' => [Maintenance::class],
            'Bill' => [Bill::class],
            'Notification' => [Notification::class],
            'Delivery' => [Delivery::class],
        ];
    }

    #[DataProvider('models')]
    public function test_factory_creates_a_valid_row(string $model): void
    {
        $instance = $model::factory()->create();

        $this->assertModelExists($instance);
    }

    public function test_user_factory_defaults_to_user_role(): void
    {
        $this->assertSame('user', User::factory()->create()->role);
    }

    public function test_category_with_equipment_cannot_be_deleted(): void
    {
        $equipment = Equipment::factory()->create();

        $this->expectException(QueryException::class);

        $equipment->category->delete();
    }

    public function test_reservation_can_have_only_one_rental(): void
    {
        $rental = Rental::factory()->create();

        $this->expectException(QueryException::class);

        Rental::factory()->create(['reservation_id' => $rental->reservation_id]);
    }

    public function test_delivery_keeps_coordinate_precision(): void
    {
        $delivery = Delivery::factory()->create([
            'latitude' => 37.7412345,
            'longitude' => -25.6756789,
        ]);

        $this->assertSame(37.7412345, $delivery->fresh()->latitude);
        $this->assertSame(-25.6756789, $delivery->fresh()->longitude);
    }

    public function test_database_seeder_runs(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('categories', 7);
        $this->assertDatabaseCount('equipment', 9);
        $this->assertDatabaseHas('equipment', ['slug' => 'coluna-line-array-2000w', 'daily_rate' => 120]);
        $this->assertDatabaseHas('users', ['email' => 'admin@example.com', 'role' => 'admin']);
        $this->assertDatabaseHas('users', ['email' => 'staff@example.com', 'role' => 'staff']);
    }
}
