<?php

namespace Tests\Feature\Relatorios;

use App\Models\Category;
use App\Models\Devolution;
use App\Models\DevolutionItem;
use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Relatórios (relatoriosopenapi_1.yaml): GET /dashboard e GET /relatorios-financeiros, só Admin.
 * Cenário em dezembro de 2026 (Açores), IVA 23%.
 */
class RelatoriosApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Equipment $led;

    private Equipment $mixer;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Atlantic/Azores', 'pagamentos.checkout.tax_rate' => 23]);
        $this->travelTo(Carbon::parse('2026-12-06 10:00', 'Atlantic/Azores'));
        $this->admin = User::factory()->admin()->create(['created_at' => now()->subYear()]);

        $video = Category::factory()->create(['name' => 'Vídeo']);
        $sound = Category::factory()->create(['name' => 'Som']);
        $this->led = Equipment::factory()->create(['name' => 'Painel LED', 'category_id' => $video->id, 'daily_rate' => 100, 'stock_total' => 4, 'is_active' => true]);
        $this->mixer = Equipment::factory()->create(['name' => 'Mesa de Mistura', 'category_id' => $sound->id, 'daily_rate' => 50, 'stock_total' => 6, 'is_active' => true]);
    }

    /** Reserva feita em $createdAt com itens [[equipamento, quantidade, dias]] e o aluguer pago. */
    private function reservation(string $createdAt, array $items, string $status = 'confirmed', bool $paid = true, ?string $start = null): Reservation
    {
        $at = Carbon::parse($createdAt, 'Atlantic/Azores')->utc();
        $reservation = Reservation::factory()->create([
            'user_id' => User::factory()->create(['name' => 'Ana', 'created_at' => $at])->id,
            'status' => $status, 'total_amount' => 999, 'expires_at' => null, 'created_at' => $at,
        ]);
        $rental = 0.0;
        foreach ($items as [$equipment, $qty, $days]) {
            $from = Carbon::parse($start ?? $createdAt)->addDays(10);
            ReservationItem::factory()->create([
                'reservation_id' => $reservation->id, 'equipment_id' => $equipment->id, 'quantity' => $qty,
                'price_per_day' => $equipment->daily_rate, 'start_date' => $from->toDateString(), 'end_date' => $from->copy()->addDays($days - 1)->toDateString(),
            ]);
            $rental += (float) $equipment->daily_rate * $qty * $days * 1.23;
        }
        if ($paid) {
            Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'payment', 'amount' => round($rental, 2), 'status' => 'completed', 'payment_method' => 'mbway', 'created_at' => $at]);
        }

        return $reservation;
    }

    public function test_only_admin(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
        $this->getJson('/api/v1/relatorios-financeiros')->assertUnauthorized();

        foreach ([User::factory()->staff()->create(), User::factory()->create()] as $user) {
            $this->actingAs($user)->getJson('/api/v1/dashboard')->assertForbidden();
            $this->actingAs($user)->getJson('/api/v1/relatorios-financeiros')->assertForbidden();
        }
    }

    public function test_dashboard_shows_site_activity(): void
    {
        $this->reservation('2026-11-10 12:00', [[$this->led, 1, 2]]);
        $this->reservation('2026-11-20 12:00', [[$this->led, 2, 1], [$this->mixer, 1, 1]]);
        $this->reservation('2026-12-02 12:00', [[$this->mixer, 1, 1]], 'in_progress');
        $this->reservation('2026-12-03 12:00', [[$this->mixer, 1, 1]], 'cancelled', paid: false); // não conta
        $this->reservation('2026-06-01 12:00', [[$this->led, 1, 1]]); // período anterior
        // hoje com o cliente: 3 unidades de 10
        $this->reservation('2026-12-01 12:00', [[$this->led, 2, 4], [$this->mixer, 1, 4]], 'in_progress', start: '2026-11-26');

        $this->actingAs($this->admin)->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('period.key', '6_months')
            ->assertJsonPath('period.from', '2026-07-01')
            ->assertJsonPath('reservations.value', 4)
            ->assertJsonPath('reservations.previous', 1)
            ->assertJsonPath('reservations.growth_percentage', 300)
            ->assertJsonPath('new_users.value', 5) // os clientes de cada reserva (o da reserva de junho conta no anterior)
            ->assertJsonPath('monthly_reservations.4', ['month' => '2026-11', 'count' => 2])
            ->assertJsonPath('monthly_reservations.5', ['month' => '2026-12', 'count' => 2])
            ->assertJsonPath('best_month', ['month' => '2026-11', 'count' => 2])
            // empate a 3 reservas: desempata pelo equipamento mais antigo
            ->assertJsonPath('top_equipment.equipment_name', 'Painel LED')
            ->assertJsonPath('top_equipment.reservations_count', 3)
            ->assertJsonPath('most_reserved.1', ['equipment_id' => $this->mixer->id, 'equipment_name' => 'Mesa de Mistura', 'reservations_count' => 3])
            ->assertJsonPath('rented_units_today', 3)
            ->assertJsonPath('total_units', 10)
            ->assertJsonPath('occupancy_rate', 30)
            ->assertJsonCount(5, 'recent_reservations')
            ->assertJsonStructure(['recent_reservations' => [['id', 'reference', 'client_name', 'equipment_summary', 'start_date', 'end_date', 'status', 'total_amount']]]);

        // Só o painel LED: o mês em que teve mais reservas
        $this->actingAs($this->admin)->getJson("/api/v1/dashboard?equipment_id={$this->led->id}")->assertOk()
            ->assertJsonPath('equipment.name', 'Painel LED')
            ->assertJsonPath('reservations.value', 3)
            ->assertJsonPath('best_month', ['month' => '2026-11', 'count' => 2])
            ->assertJsonPath('rented_units_today', 2)
            ->assertJsonPath('total_units', 4);
    }

    public function test_financial_report(): void
    {
        $big = $this->reservation('2026-11-10 12:00', [[$this->led, 2, 3]]);       // 600 × 1,23 = 738
        $this->reservation('2026-12-02 12:00', [[$this->mixer, 1, 2]], 'completed'); // 100 × 1,23 = 123
        $cancelled = $this->reservation('2026-12-03 12:00', [[$this->mixer, 1, 1]], 'cancelled');
        Payment::factory()->create(['reservations_id' => $cancelled->id, 'type' => 'refund', 'amount' => 61.5, 'status' => 'completed', 'payment_method' => 'mbway', 'created_at' => now()->subDay()]);
        $this->reservation('2026-03-01 12:00', [[$this->led, 1, 1]]); // período anterior: 123

        // devolução com atraso e danos em dezembro
        $rental = Rental::factory()->create(['reservation_id' => $big->id, 'staff_id' => $this->admin->id]);
        $dev = Devolution::factory()->create(['rental_id' => $rental->id, 'staff_id' => $this->admin->id, 'returned_at' => now()->subDays(2),
            'late_fee' => 30, 'damage_fee' => 40, 'deposit_retained_amount' => 70, 'deposit_returned' => true]);
        DevolutionItem::factory()->create(['devolutions_id' => $dev->id, 'equipment_id' => $this->led->id, 'condition_status' => 'damaged', 'quantity' => 1]);

        // manutenção: reparação de 50 € + 2 dias × 1 unidade × 100 € × 1,23 = 246 de aluguer perdido
        Maintenance::factory()->create(['equipment_id' => $this->led->id, 'staff_id' => $this->admin->id, 'quantity' => 1, 'status' => 'completed',
            'started_at' => Carbon::parse('2026-12-03 09:00', 'Atlantic/Azores')->utc(), 'completed_at' => Carbon::parse('2026-12-04 17:00', 'Atlantic/Azores')->utc(), 'cost' => 50]);

        $this->actingAs($this->admin)->getJson('/api/v1/relatorios-financeiros')->assertOk()
            ->assertJsonPath('period.key', '8_months')
            ->assertJsonPath('kpis.total_revenue.amount', 931) // 738 + 123 + 30 + 40 (o cancelado não conta)
            ->assertJsonPath('kpis.total_revenue.previous', 123)
            ->assertJsonPath('kpis.revenue_this_month.amount', 193) // 123 + 70
            ->assertJsonPath('kpis.largest_order.reservations_id', $big->id)
            ->assertJsonPath('kpis.largest_order.amount', 738)
            ->assertJsonPath('kpis.maintenance_losses', ['amount' => 296, 'repair_costs' => 50, 'lost_rentals' => 246])
            ->assertJsonPath('kpis.retained_deposits', ['amount' => 70, 'devolutions_count' => 1])
            ->assertJsonPath('kpis.late_fees', ['amount' => 30, 'late_returns_count' => 1])
            ->assertJsonPath('kpis.damage_fees', ['amount' => 40, 'damaged_items_count' => 1])
            ->assertJsonPath('kpis.refunds', ['amount' => 61.5, 'cancellations_count' => 1])
            ->assertJsonPath('best_month', ['month' => '2026-11', 'amount' => 738])
            ->assertJsonPath('top_equipment_revenue.0', ['equipment_id' => $this->led->id, 'equipment_name' => 'Painel LED', 'revenue' => 738])
            ->assertJsonPath('category_revenue_share.0.category_name', 'Vídeo')
            ->assertJsonPath('category_revenue_share.0.percentage', 85.7)
            ->assertJsonPath('recent_movements.0.type', 'refund')
            ->assertJsonPath('recent_movements.0.amount', -61.5)
            ->assertJsonPath('recent_movements.0.type_label', 'Reembolso')
            ->assertJsonPath('recent_movements.0.method_label', 'MB WAY')
            ->assertJsonStructure(['monthly_revenue' => [['month', 'amount']], 'recent_movements' => [['payment_id', 'date', 'reservations_id', 'order_reference', 'type', 'payment_method', 'status', 'amount']]]);

        // Só a mesa de mistura: a parte dela nas encomendas
        $this->actingAs($this->admin)->getJson("/api/v1/relatorios-financeiros?equipment_id={$this->mixer->id}")->assertOk()
            ->assertJsonPath('kpis.total_revenue.amount', 123)
            ->assertJsonPath('kpis.maintenance_losses.amount', 0);
    }

    public function test_custom_period_and_validation(): void
    {
        $this->reservation('2026-11-10 12:00', [[$this->led, 1, 1]]);

        $this->actingAs($this->admin)->getJson('/api/v1/dashboard?period=custom&from=2026-11-01&to=2026-11-30')->assertOk()
            ->assertJsonPath('period.label', '01/11/2026 – 30/11/2026')
            ->assertJsonPath('reservations.value', 1)
            ->assertJsonCount(1, 'monthly_reservations');

        $this->actingAs($this->admin)->getJson('/api/v1/dashboard?period=custom')->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
        $this->actingAs($this->admin)->getJson('/api/v1/dashboard?period=custom&from=2026-11-10&to=2026-11-01')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->actingAs($this->admin)->getJson('/api/v1/relatorios-financeiros?period=2_weeks')->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->actingAs($this->admin)->getJson('/api/v1/relatorios-financeiros?equipment_id=999999')->assertUnprocessable()->assertJsonValidationErrors('equipment_id');
        $this->actingAs($this->admin)->getJson('/api/v1/relatorios-financeiros?period=custom&from=2026-11-01&to=2027-01-01')->assertUnprocessable()->assertJsonValidationErrors('to');
    }
}
