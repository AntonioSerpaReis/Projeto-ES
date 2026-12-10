<?php

namespace Tests\Feature\Notificacoes;

use App\Contracts\SmsSender;
use App\Events\Reservas\ReservationConfirmed;
use App\Jobs\Reservas\PublicarLembretesReservas;
use App\Listeners\Notificacoes\AlertarUtilizador;
use App\Mail\Notificacoes\AlertaMail;
use App\Mail\Notificacoes\ComprovativoPagamentoMail;
use App\Models\Bill;
use App\Models\Delivery;
use App\Models\Notification;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Services\Notificacoes\NotificacaoService;
use App\Services\Reservas\LembretesService;
use App\Support\Eventos\DomainEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Fakes\FakeSmsSender;
use Tests\TestCase;

/**
 * Avisos pedidos para as reservas: comprovativo do pagamento (email ao cliente), nova reserva
 * (email ao Staff e Admin), véspera do início e último dia (SMS ao cliente; email à equipa no fim).
 * Todos ficam também na página de notificações.
 */
class AvisosReservaTest extends TestCase
{
    use RefreshDatabase;

    private FakeSmsSender $sms;

    private User $client;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->sms = new FakeSmsSender;
        $this->app->instance(SmsSender::class, $this->sms);

        $this->client = User::factory()->create([
            'name' => 'Ana Ribeiro', 'email' => 'ana@exemplo.pt', 'phone' => '+351912345678', 'notify_reminders' => true,
        ]);
        $this->admin = User::factory()->admin()->create(['email' => 'admin@exemplo.pt']);
        $this->staff = User::factory()->staff()->create(['email' => 'staff@exemplo.pt']);
    }

    /** Reserva de 12 a 15 dez (dias guardados nos itens). */
    private function reservation(string $status = 'confirmed', string $start = '2026-12-12', string $end = '2026-12-15'): Reservation
    {
        $reservation = Reservation::factory()->create([
            'user_id' => $this->client->id, 'status' => $status, 'expires_at' => null, 'delivery_method' => 'pickup',
        ]);
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id, 'start_date' => $start, 'end_date' => $end,
            'quantity' => 2, 'price_per_day' => 50,
        ]);

        return $reservation;
    }

    private function ref(Reservation $reservation): string
    {
        return '#'.str_pad((string) $reservation->id, 4, '0', STR_PAD_LEFT);
    }

    public function test_payment_confirmed_sends_the_receipt_to_the_client(): void
    {
        // Aluguer 2 × €50 × 3 dias (12, 13 e 14) = €300 + IVA €69 + caução €100 = €469 pagos.
        $reservation = $this->reservation(end: '2026-12-14');
        $reservation->update(['total_amount' => 469]);
        Bill::factory()->create([
            'reservations_id' => $reservation->id, 'status' => 'paid', 'invoice_number' => 'FT 2026/000042',
            'subtotal' => 300, 'tax_rate' => 23, 'tax_amount' => 69, 'total_amount' => 369,
        ]);

        ReservationConfirmed::dispatch($reservation);

        Mail::assertSent(ComprovativoPagamentoMail::class, function (ComprovativoPagamentoMail $mail) use ($reservation) {
            $html = $mail->render();

            return $mail->hasTo('ana@exemplo.pt')
                && $mail->receipt['invoice_number'] === 'FT 2026/000042'
                && $mail->invoiceUrl === route('reservas.fatura', $reservation->id)
                && str_contains($html, 'FT 2026/000042')
                && $mail->receipt['totals']['deposit'] === 100.0
                && str_contains($html, '€300,00')
                && str_contains($html, '€69,00')
                && str_contains($html, '€100,00')
                && str_contains($html, '€469,00')
                && str_contains($html, 'Ver fatura');
        });
        // O cliente não recebe também o email genérico "Reserva confirmada".
        Mail::assertNotSent(AlertaMail::class, fn (AlertaMail $mail) => $mail->hasTo('ana@exemplo.pt'));
        $this->assertDatabaseHas('notifications', [
            'users_id' => $this->client->id, 'type' => 'reservation', 'title' => "Reserva {$this->ref($reservation)} confirmada",
        ]);
    }

    public function test_new_reservation_notifies_all_staff_and_admins_by_email(): void
    {
        $reservation = $this->reservation();
        $otherStaff = User::factory()->staff()->create(['email' => 'outro@exemplo.pt']);
        Delivery::factory()->create([
            'reservations_id' => $reservation->id, 'staff_id' => $otherStaff->id, 'type' => 'delivery',
            'is_delivered' => false, 'completed_at' => null, 'city' => 'Lagoa',
            'scheduled_at' => Carbon::parse('2026-12-12 16:00', 'Atlantic/Azores')->utc(),
        ]);

        ReservationConfirmed::dispatch($reservation);

        foreach ([$this->admin, $this->staff] as $member) {
            $this->assertDatabaseHas('notifications', [
                'users_id' => $member->id, 'type' => 'reservation', 'title' => 'Nova reserva', 'reservations_id' => $reservation->id,
                'message' => "Reserva {$this->ref($reservation)} · Ana Ribeiro · 12 a 15 dez · Entrega 12 dez, 16:00. Pagamento confirmado.",
            ]);
        }
        Mail::assertSent(AlertaMail::class, fn (AlertaMail $m) => $m->hasTo('admin@exemplo.pt') && $m->heading === 'Nova reserva');
        Mail::assertSent(AlertaMail::class, fn (AlertaMail $m) => $m->hasTo('staff@exemplo.pt') && $m->heading === 'Nova reserva');

        // Quem tem a entrega atribuída recebe esse aviso (não os dois).
        $this->assertSame(['Nova entrega atribuída'], Notification::query()->where('users_id', $otherStaff->id)->pluck('title')->all());
        // Os clientes não recebem avisos da equipa.
        $this->assertSame(1, Notification::query()->where('users_id', $this->client->id)->count());
    }

    public function test_reminders_are_published_at_the_right_time_and_only_once(): void
    {
        $starting = $this->reservation('confirmed', '2026-12-12', '2026-12-15');
        $ending = $this->reservation('in_progress', '2026-12-08', '2026-12-11');
        $cancelled = $this->reservation('cancelled', '2026-12-12', '2026-12-13');
        $later = $this->reservation('confirmed', '2026-12-20', '2026-12-21');

        $service = app(LembretesService::class);

        // Antes das 09:00 nos Açores (UTC−1): nada.
        $this->assertSame(['starting' => 0, 'ending' => 0], $service->publishDue(Carbon::parse('2026-12-11 08:30', 'Atlantic/Azores')));
        $this->assertSame(['starting' => 1, 'ending' => 1], $service->publishDue(Carbon::parse('2026-12-11 09:10', 'Atlantic/Azores')));
        $this->assertSame(['starting' => 0, 'ending' => 0], $service->publishDue(Carbon::parse('2026-12-11 09:20', 'Atlantic/Azores')));

        $this->assertNotNull($starting->fresh()->start_reminder_sent_at);
        $this->assertNotNull($ending->fresh()->end_reminder_sent_at);
        $this->assertNull($cancelled->fresh()->start_reminder_sent_at);
        $this->assertNull($later->fresh()->start_reminder_sent_at);
    }

    public function test_reservation_starting_tomorrow_sends_sms_to_the_client(): void
    {
        $reservation = $this->reservation('confirmed', '2026-12-12', '2026-12-15');
        Delivery::factory()->create([
            'reservations_id' => $reservation->id, 'type' => 'delivery', 'is_delivered' => false, 'completed_at' => null,
            'scheduled_at' => Carbon::parse('2026-12-12 10:30', 'Atlantic/Azores')->utc(),
        ]);

        app(LembretesService::class)->publishDue(Carbon::parse('2026-12-11 09:00', 'Atlantic/Azores'));

        $ref = $this->ref($reservation);
        $this->assertDatabaseHas('notifications', [
            'users_id' => $this->client->id, 'type' => 'reminder', 'title' => 'A tua reserva começa amanhã',
            'message' => "A tua reserva {$ref} começa amanhã, 12 dez. Entregamos o equipamento no local por volta das 10:30.",
        ]);
        $this->assertCount(1, $this->sms->sent);
        $this->assertSame('+351912345678', $this->sms->sent[0]['phone']);
        $this->assertSame(
            "Splendid Motivation: A tua reserva {$ref} comeca amanha, 12 dez. Entregamos o equipamento no local por volta das 10:30.",
            $this->sms->sent[0]['message'],
        );
        $this->assertLessThanOrEqual(160, strlen($this->sms->sent[0]['message']));
        Mail::assertNothingSent();
    }

    public function test_reservation_ending_today_sends_sms_to_client_and_email_to_the_team(): void
    {
        $reservation = $this->reservation('in_progress', '2026-12-08', '2026-12-11');

        app(LembretesService::class)->publishDue(Carbon::parse('2026-12-11 09:00', 'Atlantic/Azores'));

        $ref = $this->ref($reservation);
        $this->assertDatabaseHas('notifications', [
            'users_id' => $this->client->id, 'type' => 'reminder', 'title' => 'A tua reserva termina hoje',
            'message' => "A tua reserva {$ref} termina hoje (11 dez). Devolve o equipamento no armazém.",
        ]);
        $this->assertCount(1, $this->sms->sent);
        $this->assertStringContainsString('termina hoje', $this->sms->sent[0]['message']);

        foreach ([$this->admin, $this->staff] as $member) {
            $this->assertDatabaseHas('notifications', [
                'users_id' => $member->id, 'type' => 'reminder', 'title' => 'Devolução a vencer',
                'message' => "A reserva {$ref} (Ana Ribeiro) termina hoje (11 dez). Devolução no armazém.",
            ]);
        }
        Mail::assertSent(AlertaMail::class, 2);
        Mail::assertNotSent(AlertaMail::class, fn (AlertaMail $m) => $m->hasTo('ana@exemplo.pt'));
    }

    public function test_sms_respects_the_profile_and_needs_a_phone(): void
    {
        $this->client->update(['notify_reminders' => false]);
        $reservation = $this->reservation('confirmed', '2026-12-12', '2026-12-15');

        app(LembretesService::class)->publishDue(Carbon::parse('2026-12-11 10:00', 'Atlantic/Azores'));

        $this->assertSame([], $this->sms->sent);
        $this->assertDatabaseHas('notifications', ['users_id' => $this->client->id, 'reservations_id' => $reservation->id, 'type' => 'reminder']);
    }

    public function test_sms_failure_keeps_the_notification(): void
    {
        $this->sms->fail = true;
        $this->reservation('confirmed', '2026-12-12', '2026-12-15');

        app(LembretesService::class)->publishDue(Carbon::parse('2026-12-11 10:00', 'Atlantic/Azores'));

        $this->assertSame(1, Notification::query()->where('users_id', $this->client->id)->count());
    }

    public function test_reminder_is_skipped_if_the_reservation_was_cancelled_meanwhile(): void
    {
        $reservation = $this->reservation('confirmed', '2026-12-12', '2026-12-15');
        $this->travelTo(Carbon::parse('2026-12-11 10:00', 'Atlantic/Azores'));

        // O evento já saiu, mas a reserva foi cancelada antes de o consumidor o tratar.
        $reservation->forceFill(['start_reminder_sent_at' => null])->save();
        Reservation::query()->whereKey($reservation->id)->update(['status' => 'cancelled']);
        app(AlertarUtilizador::class)->consume(DomainEvent::make(
            'schedule.reservation_starting', ['reservation_id' => $reservation->id, 'user_id' => $this->client->id, 'start_date' => '2026-12-12'],
        ));

        $this->assertSame(0, Notification::query()->count());
        $this->assertSame([], $this->sms->sent);
    }

    public function test_scheduler_job_runs_the_reminders(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 12:00', 'Atlantic/Azores'));
        $reservation = $this->reservation('confirmed', '2026-12-12', '2026-12-15');

        PublicarLembretesReservas::dispatch();

        $this->assertNotNull($reservation->fresh()->start_reminder_sent_at);
        $this->assertCount(1, $this->sms->sent);
    }

    public function test_sms_text_has_no_accents_and_fits_one_message(): void
    {
        $text = NotificacaoService::smsText('Reserva começa amanhã às 10:00. Devolução no armazém. '.str_repeat('x', 200));

        $this->assertStringStartsWith('Reserva comeca amanha as 10:00. Devolucao no armazem.', $text);
        $this->assertSame(160, strlen($text));
    }
}
