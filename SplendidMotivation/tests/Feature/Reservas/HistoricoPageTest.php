<?php

namespace Tests\Feature\Reservas;

use App\Models\Bill;
use App\Models\Equipment;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Página Histórico de reservas (/reservas → Cliente/Historico) com dados reais.
 */
class HistoricoPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_own_reservations_in_the_page_format(): void
    {
        $user = User::factory()->create();
        $equipment = Equipment::factory()->create(['name' => 'Coluna Line Array 2000W']);

        $confirmed = Reservation::factory()->create([
            'user_id' => $user->id, 'status' => 'confirmed', 'total_amount' => 2643.15, 'expires_at' => null,
        ]);
        ReservationItem::factory()->create([
            'reservation_id' => $confirmed->id, 'equipment_id' => $equipment->id, 'quantity' => 2,
            'start_date' => '2026-12-12', 'end_date' => '2026-12-14',
        ]);
        Payment::factory()->create([
            'reservations_id' => $confirmed->id, 'type' => 'deposit', 'amount' => 300,
            'status' => 'completed', 'payment_method' => 'credit_card',
        ]);

        Bill::query()->create([
            'reservations_id' => $confirmed->id, 'invoice_number' => 'FT 2026/000001', 'status' => 'paid',
            'subtotal' => 2000, 'tax_rate' => 23, 'tax_amount' => 460, 'total_amount' => 2460, 'issued_at' => now(),
        ]);

        // cancelada antes de pagar: sem fatura
        $cancelled = Reservation::factory()->create(['user_id' => $user->id, 'status' => 'cancelled', 'total_amount' => 90]);
        ReservationItem::factory()->create(['reservation_id' => $cancelled->id]);

        // de outro cliente: não aparece
        ReservationItem::factory()->create();

        $number = '#'.str_pad((string) $confirmed->id, 4, '0', STR_PAD_LEFT);

        $this->actingAs($user)->get('/reservas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cliente/Historico')
                ->has('reservations', 2)
                ->where('stats.total', 2)
                ->where('stats.active', 1)
                ->where('stats.cancelled', 1)
                ->where('stats.completed', 0)
                ->where('stats.invested', 2643.15)
            );

        $props = $this->actingAs($user)->get('/reservas')->viewData('page')['props'];
        $row = collect($props['reservations'])->firstWhere('id', $confirmed->id);

        $this->assertSame($number, $row['number']);
        $this->assertSame('2026-12-12', $row['start_date']);
        $this->assertSame('2026-12-14', $row['end_date']);
        $this->assertEquals(300, $row['deposit']);
        $this->assertSame('Retida até à devolução', $row['deposit_status']);
        $this->assertEquals(2643.15, $row['total']);
        $this->assertSame([['name' => 'Coluna Line Array 2000W', 'quantity' => 2, 'days' => 3]], $row['items']);
        $this->assertTrue($row['has_invoice']);
        $this->assertFalse(collect($props['reservations'])->firstWhere('id', $cancelled->id)['has_invoice']);
    }
}
