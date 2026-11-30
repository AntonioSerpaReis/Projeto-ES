<?php

namespace Tests\Feature\Equipamentos;

use App\Models\Category;
use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InventarioPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_real_inventory_with_status_and_stats(): void
    {
        $som = Category::factory()->create(['name' => 'Som']);
        $oculta = Category::factory()->create(['name' => 'Oculta', 'is_visible' => false]);
        $alugado = Equipment::factory()->for($som)->create(['name' => 'A alugado', 'stock_total' => 2]);
        $manutencao = Equipment::factory()->for($som)->create(['name' => 'B manutenção', 'stock_total' => 1]);
        Equipment::factory()->for($som)->create(['name' => 'C disponível', 'stock_total' => 3]);
        Equipment::factory()->for($oculta)->create(['name' => 'D inativo', 'is_active' => false, 'stock_total' => 4]);

        $reservation = Reservation::factory()->create(['status' => 'confirmed', 'expires_at' => null]);
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id, 'equipment_id' => $alugado->id, 'quantity' => 1,
            'start_date' => now()->toDateString(), 'end_date' => now()->addDays(2)->toDateString(),
        ]);
        Maintenance::factory()->create([
            'equipment_id' => $manutencao->id, 'quantity' => 1, 'status' => 'in_progress', 'type' => 'corrective',
            'started_at' => now()->subDay(), 'completed_at' => null,
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/inventario')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Inventario')
                ->has('categories', 2)
                ->where('categories.0.name', 'Som')
                ->where('categories.0.count', 3)
                ->where('categories.1.is_visible', false)
                ->has('equipment', 4)
                ->where('equipment.0.status', 'rented')
                ->where('equipment.0.stock_available', 1)
                ->where('equipment.0.upcoming_reservations.count', 1)
                ->where('equipment.1.status', 'maintenance')
                ->where('equipment.2.status', 'available')
                ->where('equipment.2.upcoming_reservations', null)
                ->where('equipment.3.status', 'inactive')
                ->where('stats.0.value', '6')
                ->where('stats.1.value', '4')
                ->where('stats.2.value', '1')
                ->where('stats.3.value', '1')
                ->where('stats.3.hint', '1 avaria por resolver'));
    }

    public function test_admin_uploads_photos_and_first_becomes_image_url(): void
    {
        Storage::fake(config('media-library.disk_name'));
        $equipment = Equipment::factory()->create(['image_url' => null]);

        $this->actingAs(User::factory()->admin()->create())
            ->from('/admin/inventario')
            ->post("/admin/inventario/{$equipment->id}/fotos", [
                'photos' => [UploadedFile::fake()->image('frente.jpg'), UploadedFile::fake()->image('lado.png')],
            ])
            ->assertRedirect('/admin/inventario')
            ->assertSessionHas('success', 'Fotos adicionadas.');

        $equipment->refresh();
        $this->assertCount(2, $equipment->getMedia(Equipment::PHOTOS_COLLECTION));
        $this->assertSame($equipment->getFirstMediaUrl(Equipment::PHOTOS_COLLECTION), $equipment->image_url);
    }

    public function test_photo_upload_validates_files(): void
    {
        Storage::fake(config('media-library.disk_name'));
        $equipment = Equipment::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->post("/admin/inventario/{$equipment->id}/fotos", [
                'photos' => [UploadedFile::fake()->create('manual.pdf', 10, 'application/pdf')],
            ])
            ->assertSessionHasErrors('photos.0');

        $this->actingAs(User::factory()->admin()->create())
            ->post("/admin/inventario/{$equipment->id}/fotos", [
                'photos' => [UploadedFile::fake()->image('grande.jpg')->size(6000)],
            ])
            ->assertSessionHasErrors('photos.0');
    }

    public function test_only_admin_uploads_photos(): void
    {
        $equipment = Equipment::factory()->create();

        $this->actingAs(User::factory()->staff()->create())
            ->post("/admin/inventario/{$equipment->id}/fotos", ['photos' => [UploadedFile::fake()->image('a.jpg')]])
            ->assertForbidden();
    }
}
