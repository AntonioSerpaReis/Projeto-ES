<?php

namespace Tests\Feature\Logistica;

use App\Jobs\Logistica\PublicarVesperaEntregas;
use App\Mail\Notificacoes\AlertaMail;
use App\Models\Delivery;
use App\Models\Notification;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Logistica\LembretesEntregasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Véspera das entregas (diagrama: Scheduler publica `schedule.*`): às 18h cada colaborador recebe
 * as entregas e recolhas de amanhã, na página de notificações e por email.
 */
class VesperaEntregasTest extends TestCase
{
    use RefreshDatabase;

    private function stop(User $staff, string $type, string $localTime, string $status = 'confirmed', bool $done = false): Delivery
    {
        $reservation = Reservation::factory()->create(['status' => $status, 'expires_at' => null]);

        return Delivery::factory()->create([
            'reservations_id' => $reservation->id, 'staff_id' => $staff->id, 'type' => $type,
            'is_delivered' => $done, 'completed_at' => $done ? now() : null,
            'scheduled_at' => Carbon::parse($localTime, 'Atlantic/Azores')->utc(),
        ]);
    }

    public function test_each_staff_member_gets_tomorrows_stops(): void
    {
        Mail::fake();
        $ana = User::factory()->staff()->create(['email' => 'ana@exemplo.pt']);
        $rui = User::factory()->staff()->create(['email' => 'rui@exemplo.pt']);

        $this->stop($ana, 'delivery', '2026-12-12 10:30');
        $this->stop($ana, 'delivery', '2026-12-12 09:00');
        $this->stop($ana, 'collection', '2026-12-12 17:00');
        $this->stop($rui, 'collection', '2026-12-12 11:00');
        // Não contam: outro dia, reserva por pagar, já feita.
        $this->stop($ana, 'delivery', '2026-12-13 09:00');
        $this->stop($ana, 'delivery', '2026-12-12 12:00', 'pending');
        $this->stop($rui, 'delivery', '2026-12-12 12:00', 'confirmed', done: true);

        $published = app(LembretesEntregasService::class)->publishTomorrow(Carbon::parse('2026-12-11 18:00', 'Atlantic/Azores'));

        $this->assertSame(2, $published);
        $this->assertDatabaseHas('notifications', [
            'users_id' => $ana->id, 'type' => 'delivery', 'title' => 'Entregas amanhã',
            'message' => 'Tens 2 entregas e 1 recolha agendadas para 12 dez. A primeira é às 09:00. A rota otimizada está no painel.',
        ]);
        $this->assertDatabaseHas('notifications', [
            'users_id' => $rui->id, 'type' => 'pickup', 'title' => 'Recolhas amanhã',
            'message' => 'Tens 1 recolha agendada para 12 dez. A primeira é às 11:00. A rota otimizada está no painel.',
        ]);
        Mail::assertSent(AlertaMail::class, fn (AlertaMail $m) => $m->hasTo('ana@exemplo.pt') && $m->actionUrl === url('/ops/entregas'));
        Mail::assertSent(AlertaMail::class, fn (AlertaMail $m) => $m->hasTo('rui@exemplo.pt') && $m->actionUrl === url('/ops/recolhas'));
    }

    public function test_running_twice_does_not_repeat_the_notice(): void
    {
        $ana = User::factory()->staff()->create();
        $this->stop($ana, 'delivery', '2026-12-12 10:30');
        $service = app(LembretesEntregasService::class);

        $service->publishTomorrow(Carbon::parse('2026-12-11 18:00', 'Atlantic/Azores'));
        $service->publishTomorrow(Carbon::parse('2026-12-11 18:05', 'Atlantic/Azores'));

        $this->assertSame(1, Notification::query()->where('users_id', $ana->id)->count());
    }

    public function test_scheduler_job_and_schedule(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 18:00', 'Atlantic/Azores'));
        $ana = User::factory()->staff()->create();
        $this->stop($ana, 'delivery', '2026-12-12 10:30');

        PublicarVesperaEntregas::dispatch();

        $this->assertSame(1, Notification::query()->where('users_id', $ana->id)->count());

        $this->artisan('schedule:list')->expectsOutputToContain('PublicarVesperaEntregas');
    }
}
