<?php

namespace Tests\Feature\Notificacoes;

use App\Models\Notification;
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

    public function test_staff_page_splits_deliveries_and_collections(): void
    {
        $staff = User::factory()->staff()->create();
        Notification::factory()->create(['users_id' => $staff->id, 'type' => 'delivery', 'created_at' => now()]);
        Notification::factory()->create(['users_id' => $staff->id, 'type' => 'pickup', 'created_at' => now()->subMinute()]);

        $this->actingAs($staff)->get('/ops/notificacoes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/Notificacoes')
                ->has('notifications', 2)
                ->where('notifications.0.category', 'entregas')
                ->where('notifications.0.action.href', '/ops/entregas')
                ->where('notifications.1.category', 'recolhas')
                ->where('notifications.1.action.href', '/ops/recolhas'));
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
