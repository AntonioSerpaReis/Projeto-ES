<?php

namespace Tests\Feature\Notificacoes;

use App\Events\Reservas\ReservationConfirmed;
use App\Mail\Notificacoes\AlertaMail;
use App\Models\Delivery;
use App\Models\Notification;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Services\Notificacoes\NotificacaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * Email que acompanha cada notificação (Mailpit em local, Amazon SES em produção).
 */
class NotificacoesEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_sends_email_with_the_notification(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'cliente@exemplo.pt', 'notify_reservations' => true]);

        app(NotificacaoService::class)->notify($user->id, 'reservation', 'Reserva #0418 confirmada', 'Pagamento recebido.', null);

        Mail::assertSent(AlertaMail::class, fn (AlertaMail $mail) => $mail->hasTo('cliente@exemplo.pt')
            && $mail->heading === 'Reserva #0418 confirmada'
            && $mail->body === 'Pagamento recebido.'
            && $mail->actionUrl === url('/notificacoes'));
    }

    public function test_respects_the_profile_preference(): void
    {
        Mail::fake();
        $user = User::factory()->create(['notify_reservations' => false]);

        app(NotificacaoService::class)->notify($user->id, 'reservation', 'Reserva cancelada', 'Texto.', null);

        Mail::assertNothingSent();
        $this->assertSame(1, Notification::query()->count(), 'a notificação no site é criada na mesma');
    }

    public function test_confirmed_reservation_emails_client_and_staff(): void
    {
        Mail::fake();
        $client = User::factory()->create(['email' => 'cliente@exemplo.pt', 'notify_reservations' => true]);
        $staff = User::factory()->staff()->create(['email' => 'staff@exemplo.pt']);
        $reservation = Reservation::factory()->create(['user_id' => $client->id, 'status' => 'confirmed', 'expires_at' => null]);
        ReservationItem::factory()->create(['reservation_id' => $reservation->id]);
        Delivery::factory()->create([
            'reservations_id' => $reservation->id, 'staff_id' => $staff->id, 'type' => 'delivery',
            'is_delivered' => false, 'completed_at' => null,
        ]);

        ReservationConfirmed::dispatch($reservation);

        Mail::assertSent(AlertaMail::class, fn (AlertaMail $mail) => $mail->hasTo('cliente@exemplo.pt')
            && $mail->actionUrl === url('/reservas'));
        Mail::assertSent(AlertaMail::class, fn (AlertaMail $mail) => $mail->hasTo('staff@exemplo.pt')
            && $mail->heading === 'Nova entrega atribuída'
            && $mail->actionUrl === url('/ops/entregas'));
    }

    public function test_email_failure_keeps_the_notification(): void
    {
        $user = User::factory()->create();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SES indisponível'));

        $notification = app(NotificacaoService::class)->notify($user->id, 'reservation', 'Título', 'Texto.', null);

        $this->assertTrue($notification->exists);
        $this->assertSame(1, Notification::query()->count());
    }

    public function test_email_renders_in_portuguese(): void
    {
        $html = (new AlertaMail('Ana', 'Reserva #0418 confirmada', 'Pagamento recebido.', 'Ver as minhas reservas', 'http://localhost/reservas'))->render();

        $this->assertStringContainsString('Olá Ana', $html);
        $this->assertStringContainsString('Reserva #0418 confirmada', $html);
        $this->assertStringContainsString('Ver as minhas reservas', $html);
        $this->assertStringContainsString('Todos os direitos reservados.', $html);
    }
}
