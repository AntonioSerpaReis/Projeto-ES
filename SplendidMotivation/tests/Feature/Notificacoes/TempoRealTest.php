<?php

namespace Tests\Feature\Notificacoes;

use App\Events\Reservas\ReservationCancelled;
use App\Events\Reservas\ReservationConfirmed;
use App\Events\Web\NotificacaoCriada;
use App\Events\Web\ReservaAtualizada;
use App\Models\Notification;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Services\Notificacoes\NotificacaoService;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Tempo real (diagrama: Notificações API publica `notification.created`; a Web EAPI consome
 * `notification.created` e `reservation.*` e envia pelo WebSocket, no canal privado do utilizador).
 */
class TempoRealTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_notification_is_sent_to_the_user_channel(): void
    {
        Event::fake([NotificacaoCriada::class, ReservaAtualizada::class]);
        $user = User::factory()->create();
        Notification::factory()->create(['users_id' => $user->id, 'is_read' => false]);

        $created = app(NotificacaoService::class)->notify($user->id, 'reservation', 'Reserva #0007 confirmada', 'Pagamento recebido.', null);

        Event::assertDispatched(NotificacaoCriada::class, function (NotificacaoCriada $e) use ($user, $created) {
            $payload = $e->broadcastWith();

            return $e->broadcastOn()->name === 'private-App.Models.User.'.$user->id
                && $e->broadcastAs() === 'notification.created'
                && $payload['unread_count'] === 2
                && $payload['notification']['id'] === $created->id
                && $payload['notification']['title'] === 'Reserva #0007 confirmada'
                && $payload['notification']['body'] === 'Pagamento recebido.'
                && $payload['notification']['read'] === false
                && $payload['notification']['when'] === 'Agora';
        });
    }

    public function test_reservation_changes_are_sent_to_the_client_channel(): void
    {
        Event::fake([NotificacaoCriada::class, ReservaAtualizada::class]);
        $client = User::factory()->create();
        $reservation = Reservation::factory()->create(['user_id' => $client->id, 'status' => 'confirmed', 'expires_at' => null]);
        ReservationItem::factory()->create(['reservation_id' => $reservation->id]);

        ReservationConfirmed::dispatch($reservation);
        $reservation->update(['status' => 'cancelled']);
        ReservationCancelled::dispatch($reservation, 'client_request');

        Event::assertDispatched(ReservaAtualizada::class, fn (ReservaAtualizada $e) => $e->broadcastOn()->name === 'private-App.Models.User.'.$client->id
            && $e->broadcastWith() === ['reservation_id' => $reservation->id, 'status' => 'cancelled', 'event' => 'reservation.cancelled']);
        Event::assertDispatched(ReservaAtualizada::class, fn (ReservaAtualizada $e) => $e->event === 'reservation.confirmed');
    }

    public function test_websocket_failure_does_not_break_notifications(): void
    {
        // Reverb em baixo: o envio falha, a notificação fica gravada.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's',
            'broadcasting.connections.reverb.app_id' => 'a',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);
        $user = User::factory()->create();

        app(NotificacaoService::class)->notify($user->id, 'reservation', 'Título', 'Texto.', null);

        $this->assertSame(1, Notification::query()->where('users_id', $user->id)->count());
    }

    /** Driver Reverb (chaves de teste) com os canais de routes/channels.php registados nele. */
    private function useReverbBroadcaster(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test',
        ]);
        app(BroadcastManager::class)->purge();
        require base_path('routes/channels.php');
    }

    public function test_users_can_only_join_their_own_channel(): void
    {
        $this->useReverbBroadcaster();
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)
            ->post('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-App.Models.User.'.$user->id])
            ->assertOk()
            ->assertJsonStructure(['auth']);

        $this->actingAs($user)
            ->post('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-App.Models.User.'.$other->id])
            ->assertForbidden();
    }

    public function test_channel_auth_requires_login(): void
    {
        $this->useReverbBroadcaster();

        $this->post('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-App.Models.User.1'])
            ->assertForbidden();
    }
}
