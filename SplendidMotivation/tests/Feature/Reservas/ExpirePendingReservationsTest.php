<?php

namespace Tests\Feature\Reservas;

use App\Events\Reservas\ReservationExpired;
use App\Jobs\Reservas\ExpirePendingReservations;
use App\Models\Reservation;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Job agendado que cancela as reservas `pending` cujo bloqueio do checkout expirou sem pagamento.
 */
class ExpirePendingReservationsTest extends TestCase
{
    use RefreshDatabase;

    private function pending(int $expiredMinutesAgo): Reservation
    {
        return Reservation::factory()->create([
            'status' => 'pending',
            'expires_at' => now()->subMinutes($expiredMinutesAgo),
        ]);
    }

    public function test_cancels_pending_reservations_expired_beyond_the_grace_period(): void
    {
        Event::fake([ReservationExpired::class]);
        config(['reservas.expiry_grace_minutes' => 15]);

        $old = $this->pending(16);
        $recent = $this->pending(5);          // ainda dentro da margem (ex.: MB WAY em curso)
        $active = $this->pending(-10);        // bloqueio ainda ativo
        $confirmed = Reservation::factory()->create(['status' => 'confirmed', 'expires_at' => null]);

        ExpirePendingReservations::dispatchSync();

        $this->assertSame('cancelled', $old->fresh()->status);
        $this->assertNull($old->fresh()->expires_at);
        $this->assertSame('pending', $recent->fresh()->status);
        $this->assertSame('pending', $active->fresh()->status);
        $this->assertSame('confirmed', $confirmed->fresh()->status);

        Event::assertDispatchedTimes(ReservationExpired::class, 1);
        Event::assertDispatched(ReservationExpired::class, fn ($e) => $e->reservation->id === $old->id);
    }

    public function test_is_idempotent(): void
    {
        Event::fake([ReservationExpired::class]);

        $this->pending(60);

        ExpirePendingReservations::dispatchSync();
        ExpirePendingReservations::dispatchSync();

        Event::assertDispatchedTimes(ReservationExpired::class, 1);
    }

    public function test_is_scheduled_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->description, ExpirePendingReservations::class));

        $this->assertNotNull($event, 'O job não está agendado em routes/console.php.');
        $this->assertSame('* * * * *', $event->expression);
    }
}
