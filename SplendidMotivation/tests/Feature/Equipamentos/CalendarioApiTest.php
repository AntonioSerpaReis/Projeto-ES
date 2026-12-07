<?php

namespace Tests\Feature\Equipamentos;

use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/v1/admin/equipamentos/{id}/calendario (equipamentosopenapi_1.yaml).
 */
class CalendarioApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Equipment $equipment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-07 12:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->equipment = Equipment::factory()->create(['name' => 'Painel LED', 'stock_total' => 4]);
    }

    private function book(string $status, string $start, string $end, int $quantity, ?User $client = null): Reservation
    {
        $reservation = Reservation::factory()->create([
            'user_id' => ($client ?? User::factory()->create())->id,
            'status' => $status,
            'expires_at' => $status === 'pending' ? now()->addMinutes(10) : null,
        ]);
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id, 'equipment_id' => $this->equipment->id,
            'quantity' => $quantity, 'start_date' => $start, 'end_date' => $end,
        ]);

        return $reservation;
    }

    private function url(string $from = '2026-12-10', string $to = '2026-12-16', ?int $id = null): string
    {
        return '/api/v1/admin/equipamentos/'.($id ?? $this->equipment->id)."/calendario?from={$from}&to={$to}";
    }

    public function test_days_count_reservations_and_maintenance_like_the_anti_double_booking(): void
    {
        $confirmed = $this->book('confirmed', '2026-12-12', '2026-12-14', 2, User::factory()->create(['name' => 'Ana Ribeiro']));
        $this->book('cancelled', '2026-12-12', '2026-12-14', 2);
        $this->book('pending', '2026-12-13', '2026-12-13', 1);
        $done = $this->book('completed', '2026-12-01', '2026-12-10', 1);
        Maintenance::factory()->create([
            'equipment_id' => $this->equipment->id, 'quantity' => 1, 'status' => 'in_progress',
            'started_at' => '2026-12-14 09:00:00', 'expected_end_at' => '2026-12-15', 'completed_at' => null, 'description' => 'Ecrã partido',
        ]);

        $response = $this->actingAs($this->admin)->getJson($this->url())->assertOk()
            ->assertJsonStructure([
                'equipment' => ['id', 'name', 'stock_total', 'is_active'],
                'from', 'to',
                'days' => [['date', 'stock', 'reserved', 'maintenance', 'available']],
                'events' => [['type', 'id', 'title', 'status', 'start', 'end', 'quantity']],
            ])
            ->assertJsonCount(7, 'days');

        $days = collect($response->json('days'))->keyBy('date');
        $this->assertSame([0, 0, 4], [$days['2026-12-11']['reserved'], $days['2026-12-11']['maintenance'], $days['2026-12-11']['available']]);
        $this->assertSame(3, $days['2026-12-13']['reserved']); // confirmada (2) + pendente válida (1); a cancelada não conta
        $this->assertSame(1, $days['2026-12-13']['available']);
        // O último dia da reserva também conta (intervalo inclusivo) e a manutenção tira 1 unidade.
        $this->assertSame([2, 1, 1], [$days['2026-12-14']['reserved'], $days['2026-12-14']['maintenance'], $days['2026-12-14']['available']]);
        $this->assertSame([0, 1, 3], [$days['2026-12-15']['reserved'], $days['2026-12-15']['maintenance'], $days['2026-12-15']['available']]);

        $events = collect($response->json('events'));
        $this->assertSame('#'.str_pad((string) $confirmed->id, 4, '0', STR_PAD_LEFT).' · Ana Ribeiro', $events->firstWhere('id', $confirmed->id)['title']);
        $this->assertSame('completed', $events->firstWhere('id', $done->id)['status']);
        $this->assertTrue($events->contains(fn ($e) => $e['type'] === 'maintenance' && $e['end'] === '2026-12-15' && str_contains($e['title'], 'Ecrã partido')));
        $this->assertCount(3, $events->where('type', 'reservation')); // a cancelada fica de fora
    }

    public function test_errors(): void
    {
        $this->getJson($this->url())->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($this->url())->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->getJson($this->url())->assertForbidden();
        $this->actingAs($this->admin)->getJson($this->url(id: 999999))->assertNotFound();
        $this->actingAs($this->admin)->getJson('/api/v1/admin/equipamentos/'.$this->equipment->id.'/calendario')
            ->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
        $this->actingAs($this->admin)->getJson($this->url('2026-12-16', '2026-12-10'))->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->actingAs($this->admin)->getJson($this->url('2026-12-01', '2027-03-31'))->assertUnprocessable()->assertJsonValidationErrors('to');
    }
}
