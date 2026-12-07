<?php

namespace Tests\Feature\Relatorios;

use App\Models\Equipment;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Exportações do relatório financeiro (CSV e PDF), só Admin. */
class ExportacoesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Atlantic/Azores', 'pagamentos.checkout.tax_rate' => 23]);
        $this->travelTo(Carbon::parse('2026-12-06 10:00', 'Atlantic/Azores'));
        $this->admin = User::factory()->admin()->create();

        $equipment = Equipment::factory()->create(['name' => 'Painel LED', 'daily_rate' => 100]);
        $reservation = Reservation::factory()->create(['status' => 'confirmed', 'expires_at' => null, 'created_at' => now()->subDays(3)]);
        ReservationItem::factory()->create(['reservation_id' => $reservation->id, 'equipment_id' => $equipment->id, 'quantity' => 1, 'price_per_day' => 100, 'start_date' => '2026-12-10', 'end_date' => '2026-12-12']);
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'payment', 'amount' => 246, 'status' => 'completed', 'payment_method' => 'credit_card', 'card_brand' => 'visa', 'card_last4' => '4242', 'created_at' => now()->subDays(3)]);
    }

    public function test_csv_export(): void
    {
        $response = $this->actingAs($this->admin)->get('/api/v1/relatorios-financeiros/export/csv?period=1_month')->assertOk();

        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="relatorio_financeiro_2026-12-01_2026-12-06.csv"', $response->headers->get('Content-Disposition'));

        $csv = $response->getContent();
        $this->assertStringStartsWith("\u{FEFF}", $csv);
        $this->assertStringContainsString('Faturado;246,00;', $csv);
        $this->assertStringContainsString('2026-12;246,00', $csv);
        $this->assertStringContainsString(';Pagamento;"Visa •••• 4242";Concluído;246,00', $csv);
    }

    public function test_pdf_export(): void
    {
        $response = $this->actingAs($this->admin)->get('/api/v1/relatorios-financeiros/export/pdf?period=1_month')->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="relatorio_financeiro_2026-12-01_2026-12-06.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_exports_are_admin_only_and_validate_filters(): void
    {
        $this->getJson('/api/v1/relatorios-financeiros/export/csv')->assertUnauthorized();
        $this->getJson('/api/v1/relatorios-financeiros/export/pdf')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/v1/relatorios-financeiros/export/pdf')->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->getJson('/api/v1/relatorios-financeiros/export/csv')->assertForbidden();
        $this->actingAs($this->admin)->getJson('/api/v1/relatorios-financeiros/export/csv?period=custom')->assertUnprocessable();
    }
}
