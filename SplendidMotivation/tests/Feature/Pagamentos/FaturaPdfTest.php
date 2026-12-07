<?php

namespace Tests\Feature\Pagamentos;

use App\Models\Bill;
use App\Models\Equipment;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fatura em PDF (reservasopenapi_1.yaml): GET /reservas/{id}/fatura com `Accept: application/pdf` e
 * GET /reservas/{id}/fatura/pdf (link do botão "Descarregar PDF").
 */
class FaturaPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Reservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['name' => 'Ana Ribeiro', 'nif' => '123456789']);
        $this->reservation = Reservation::factory()->create(['user_id' => $this->user->id, 'status' => 'confirmed', 'delivery_method' => 'pickup', 'expires_at' => null]);
        ReservationItem::factory()->create([
            'reservation_id' => $this->reservation->id, 'equipment_id' => Equipment::factory()->create(['name' => 'Painel LED'])->id,
            'quantity' => 1, 'price_per_day' => 100, 'start_date' => '2026-12-10', 'end_date' => '2026-12-12',
        ]);
        Payment::factory()->create(['reservations_id' => $this->reservation->id, 'type' => 'payment', 'amount' => 246, 'status' => 'completed',
            'payment_method' => 'credit_card', 'card_brand' => 'visa', 'card_last4' => '4242', 'transaction_reference' => 'pi_1']);
    }

    private function bill(string $status = 'paid'): Bill
    {
        return Bill::factory()->create([
            'reservations_id' => $this->reservation->id, 'invoice_number' => 'FT 2026/000418', 'status' => $status,
            'subtotal' => 200, 'tax_rate' => 23, 'tax_amount' => 46, 'total_amount' => 246, 'issued_at' => now(),
        ]);
    }

    public function test_downloads_the_invoice_pdf(): void
    {
        $this->bill();

        $response = $this->actingAs($this->user)->get("/api/v1/reservas/{$this->reservation->id}/fatura/pdf")->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="fatura_FT-2026-000418.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_accept_header_returns_pdf_and_json_still_works(): void
    {
        $this->bill();

        $pdf = $this->actingAs($this->user)->get("/api/v1/reservas/{$this->reservation->id}/fatura", ['Accept' => 'application/pdf'])->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $this->actingAs($this->user)->getJson("/api/v1/reservas/{$this->reservation->id}/fatura")->assertOk()->assertJsonPath('invoice_number', 'FT 2026/000418');
    }

    public function test_cancelled_invoice_is_still_downloadable(): void
    {
        $this->bill('cancelled');

        $this->actingAs($this->user)->get("/api/v1/reservas/{$this->reservation->id}/fatura/pdf")->assertOk();
    }

    public function test_access_rules(): void
    {
        $this->getJson("/api/v1/reservas/{$this->reservation->id}/fatura/pdf")->assertUnauthorized();
        $this->actingAs($this->user)->getJson("/api/v1/reservas/{$this->reservation->id}/fatura/pdf")->assertNotFound(); // ainda sem fatura

        $this->bill();
        $this->actingAs(User::factory()->create())->getJson("/api/v1/reservas/{$this->reservation->id}/fatura/pdf")->assertForbidden();
        $this->actingAs($this->user)->getJson('/api/v1/reservas/999999/fatura/pdf')->assertNotFound();
    }

    public function test_invoice_page_shows_the_card(): void
    {
        $this->bill();

        $this->actingAs($this->user)->get("/reservas/{$this->reservation->id}/fatura")->assertOk()
            ->assertInertia(fn ($page) => $page->component('Cliente/Fatura')->where('order.payment_method', 'Visa •••• 4242'));
    }
}
