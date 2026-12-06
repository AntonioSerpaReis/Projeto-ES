<?php

namespace Tests\Feature\Notificacoes;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * /api/v1/notificacoes, /notificacoes/{id}/ler e /notificacoes/ler-todas (auth_notificacoesopenapi_1.yaml).
 */
class NotificacoesApiTest extends TestCase
{
    use RefreshDatabase;

    private const FIELDS = [
        'id', 'users_id', 'reservations_id', 'type', 'title', 'message', 'is_read', 'created_at', 'updated_at',
    ];

    private function notificationFor(User $user, array $attributes = []): Notification
    {
        return Notification::factory()->create(array_merge([
            'users_id' => $user->id,
            'reservations_id' => null,
            'type' => 'reservation',
            'is_read' => false,
        ], $attributes));
    }

    // ---------- GET /notificacoes ----------

    public function test_lists_only_own_notifications_newest_first_with_unread_count(): void
    {
        $user = User::factory()->create();
        $old = $this->notificationFor($user, ['is_read' => true, 'created_at' => now()->subDay()]);
        $new = $this->notificationFor($user, ['created_at' => now()]);
        $this->notificationFor($user, ['created_at' => now()->subHour()]);
        $this->notificationFor(User::factory()->create());

        $response = $this->actingAs($user)->getJson('/api/v1/notificacoes')
            ->assertOk()
            ->assertJsonPath('unread_count', 2)
            ->assertJsonCount(3, 'items')
            ->assertJsonStructure(['unread_count', 'items' => ['*' => self::FIELDS]]);

        $this->assertSame($new->id, $response->json('items.0.id'));
        $this->assertSame($old->id, $response->json('items.2.id'));
        $this->assertFalse($response->json('items.0.is_read'));
    }

    public function test_filters_by_type_and_read_state(): void
    {
        $user = User::factory()->create();
        $this->notificationFor($user, ['type' => 'deposit']);
        $this->notificationFor($user, ['type' => 'deposit', 'is_read' => true]);
        $this->notificationFor($user, ['type' => 'reservation']);

        $this->actingAs($user)->getJson('/api/v1/notificacoes?type=deposit')
            ->assertOk()->assertJsonCount(2, 'items');

        $this->actingAs($user)->getJson('/api/v1/notificacoes?type=deposit&is_read=false')
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.is_read', false);

        $this->actingAs($user)->getJson('/api/v1/notificacoes?is_read=true')
            ->assertOk()->assertJsonCount(1, 'items');
    }

    public function test_staff_also_has_notifications(): void
    {
        $staff = User::factory()->staff()->create();
        $this->notificationFor($staff, ['type' => 'delivery']);

        $this->actingAs($staff)->getJson('/api/v1/notificacoes?type=delivery')
            ->assertOk()->assertJsonPath('unread_count', 1)->assertJsonCount(1, 'items');
    }

    public function test_invalid_filters_return_422(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/notificacoes?type=promo')
            ->assertUnprocessable()->assertJsonValidationErrors('type');

        $this->actingAs($user)->getJson('/api/v1/notificacoes?is_read=talvez')
            ->assertUnprocessable()->assertJsonValidationErrors('is_read');
    }

    public function test_list_requires_authentication(): void
    {
        $this->getJson('/api/v1/notificacoes')->assertUnauthorized();
    }

    // ---------- PATCH /notificacoes/{id}/ler ----------

    public function test_marks_own_notification_as_read(): void
    {
        $user = User::factory()->create();
        $notification = $this->notificationFor($user);

        $this->actingAs($user)->patchJson("/api/v1/notificacoes/{$notification->id}/ler")
            ->assertOk()
            ->assertJsonStructure(self::FIELDS)
            ->assertJsonPath('id', $notification->id)
            ->assertJsonPath('is_read', true);

        $this->assertTrue($notification->fresh()->is_read);
    }

    public function test_cannot_mark_notification_of_another_user(): void
    {
        $notification = $this->notificationFor(User::factory()->create());

        $this->actingAs(User::factory()->create())->patchJson("/api/v1/notificacoes/{$notification->id}/ler")
            ->assertForbidden();

        $this->assertFalse($notification->fresh()->is_read);
    }

    public function test_mark_unknown_notification_returns_404(): void
    {
        $this->actingAs(User::factory()->create())->patchJson('/api/v1/notificacoes/999999/ler')
            ->assertNotFound();
    }

    public function test_mark_read_requires_authentication(): void
    {
        $notification = $this->notificationFor(User::factory()->create());

        $this->patchJson("/api/v1/notificacoes/{$notification->id}/ler")->assertUnauthorized();
    }

    // ---------- POST /notificacoes/ler-todas ----------

    public function test_marks_all_own_notifications_as_read(): void
    {
        $user = User::factory()->create();
        $this->notificationFor($user);
        $this->notificationFor($user);
        $this->notificationFor($user, ['is_read' => true]);
        $other = $this->notificationFor(User::factory()->create());

        $this->actingAs($user)->postJson('/api/v1/notificacoes/ler-todas')
            ->assertOk()
            ->assertJsonPath('message', 'Todas as notificações foram marcadas como lidas.')
            ->assertJsonPath('updated_count', 2);

        $this->assertSame(0, Notification::query()->where('users_id', $user->id)->where('is_read', false)->count());
        $this->assertFalse($other->fresh()->is_read);
    }

    public function test_mark_all_requires_authentication(): void
    {
        $this->postJson('/api/v1/notificacoes/ler-todas')->assertUnauthorized();
    }
}
