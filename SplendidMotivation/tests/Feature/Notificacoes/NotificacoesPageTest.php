<?php

namespace Tests\Feature\Notificacoes;

use App\Models\Delivery;
use App\Models\Notification;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Notificacoes\NotificationPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Páginas de notificações do cliente (ecrã 10) e do Staff (ecrã 31) com dados reais, e o contador
 * `notifications_unread` partilhado com a navbar.
 */
class NotificacoesPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_page_shows_own_notifications_and_unread_count(): void
    {
        $user = User::factory()->create();
        Notification::factory()->create([
            'users_id' => $user->id, 'type' => 'reservation', 'title' => 'Reserva #0418 confirmada',
            'message' => 'Pagamento recebido.', 'is_read' => false, 'created_at' => now()->subMinutes(5),
        ]);
        Notification::factory()->create(['users_id' => $user->id, 'is_read' => true, 'created_at' => now()->subDays(3)]);
        Notification::factory()->create(['users_id' => User::factory()->create()->id]);

        $this->actingAs($user)->get('/notificacoes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cliente/Notificacoes')
                ->has('notifications', 2)
                ->where('notifications.0.title', 'Reserva #0418 confirmada')
                ->where('notifications.0.body', 'Pagamento recebido.')
                ->where('notifications.0.read', false)
                ->where('notifications.0.when', 'Há 5 min')
                ->where('notifications_unread', 1));
    }

    public function test_staff_page_puts_every_notification_in_a_tab(): void
    {
        $staff = User::factory()->staff()->create();
        $types = ['delivery', 'pickup', 'reservation', 'deposit', 'reminder', 'catalog'];
        foreach ($types as $i => $type) {
            Notification::factory()->create(['users_id' => $staff->id, 'type' => $type, 'reservations_id' => null, 'created_at' => now()->subMinutes($i)]);
        }

        $this->actingAs($staff)->get('/ops/notificacoes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/Notificacoes')
                ->has('notifications', 6)
                ->where('notifications.0.category', 'entregas')
                ->where('notifications.1.category', 'entregas')   // recolha
                ->where('notifications.2.category', 'reservas')
                ->where('notifications.3.category', 'devolucoes') // acertos e devoluções registadas
                ->where('notifications.4.category', 'devolucoes') // devolução a vencer
                ->where('notifications.5.category', null));      // só em "Todas"
    }

    public function test_staff_notifications_link_to_the_order(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 18:00', 'Atlantic/Azores'));
        $staff = User::factory()->staff()->create();
        $mine = Reservation::factory()->create(['status' => 'confirmed']);
        $other = Reservation::factory()->create(['status' => 'confirmed']);
        $stop = Delivery::factory()->create(['reservations_id' => $mine->id, 'staff_id' => $staff->id, 'type' => 'collection']);

        $assigned = Notification::factory()->create(['users_id' => $staff->id, 'type' => 'pickup', 'reservations_id' => $mine->id, 'created_at' => now()]);
        $newReservation = Notification::factory()->create(['users_id' => $staff->id, 'type' => 'reservation', 'reservations_id' => $other->id, 'created_at' => now()->subMinute()]);
        $tomorrow = Notification::factory()->create(['users_id' => $staff->id, 'type' => 'delivery', 'reservations_id' => null, 'created_at' => now()->subMinutes(2)]);

        $this->actingAs($staff)->get('/ops/notificacoes')
            ->assertInertia(fn (Assert $page) => $page
                ->where('notifications.0.id', $assigned->id)
                ->where('notifications.0.action', ['label' => 'Ver encomenda', 'href' => '/ops/entregas/'.$stop->id])
                ->where('notifications.1.id', $newReservation->id)
                ->where('notifications.1.action', ['label' => 'Ver encomenda', 'href' => '/ops/reservas/'.$other->id])
                ->where('notifications.2.id', $tomorrow->id)
                ->where('notifications.2.action', ['label' => 'Ver entregas', 'href' => '/ops/entregas?date=2026-12-12']));
    }

    public function test_when_label(): void
    {
        config(['app.display_timezone' => 'Atlantic/Azores']);
        $now = Carbon::parse('2026-12-10 15:00', 'Atlantic/Azores');

        $this->assertSame('Agora', NotificationPresenter::when($now->copy()->subSeconds(20), $now));
        $this->assertSame('Há 10 min', NotificationPresenter::when($now->copy()->subMinutes(10), $now));
        $this->assertSame('Há 3 h', NotificationPresenter::when($now->copy()->subHours(3), $now));
        $this->assertSame('Ontem', NotificationPresenter::when($now->copy()->subDay(), $now));
        $this->assertSame('02 nov', NotificationPresenter::when(Carbon::parse('2026-11-02 09:00', 'Atlantic/Azores'), $now));
    }
}
