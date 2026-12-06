<?php

namespace Tests\Feature\Eventos;

use App\Contracts\EventPublisher;
use App\Events\Logistica\DeliveryCompleted;
use App\Events\Pagamentos\DepositHoldLost;
use App\Events\Pagamentos\PaymentConfirmed;
use App\Events\Pagamentos\PaymentFailed;
use App\Events\Reservas\ReservationCancelled;
use App\Events\Reservas\ReservationConfirmed;
use App\Events\Reservas\ReservationCreated;
use App\Events\Reservas\ReservationExpired;
use App\Events\Utilizadores\UserRegistered;
use App\Integrations\RabbitMq\RabbitMqEventPublisher;
use App\Jobs\Eventos\ProcessarEvento;
use App\Models\Delivery;
use App\Models\Notification;
use App\Models\Reservation;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Eventos\DomainEvent;
use App\Support\Eventos\EventRouter;
use App\Support\Eventos\SyncEventPublisher;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Fakes\FakeEventPublisher;
use Tests\TestCase;

/**
 * Eventos de domínio no barramento (RabbitMQ, exchange topic splendid.events): o que se publica,
 * para que consumidores vai e o controlo de duplicados.
 */
class EventosDeDominioTest extends TestCase
{
    use RefreshDatabase;

    private FakeEventPublisher $bus;

    private User $client;

    private Reservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bus = new FakeEventPublisher;
        $this->app->instance(EventPublisher::class, $this->bus);

        $this->client = User::factory()->create();
        $this->reservation = Reservation::factory()->create(['user_id' => $this->client->id, 'status' => 'confirmed', 'expires_at' => null]);
    }

    public function test_application_events_are_published_with_routing_key_and_envelope(): void
    {
        $delivery = Delivery::factory()->create(['reservations_id' => $this->reservation->id, 'type' => 'collection']);

        ReservationCreated::dispatch($this->reservation);
        ReservationConfirmed::dispatch($this->reservation);
        ReservationCancelled::dispatch($this->reservation, 'client_request', 'texto livre do cliente');
        ReservationExpired::dispatch($this->reservation);
        PaymentConfirmed::dispatch($this->reservation->id, 'credit_card', 350.5, [1, 2]);
        PaymentFailed::dispatch($this->reservation->id, 'mbway', 'Recusado');
        DepositHoldLost::dispatch($this->reservation->id, 300.0, 'card_declined');
        DeliveryCompleted::dispatch($delivery);
        UserRegistered::dispatch($this->client);

        $this->assertSame([
            'reservation.created', 'reservation.confirmed', 'reservation.cancelled', 'reservation.expired',
            'payment.confirmed', 'payment.failed', 'payment.deposit_failed', 'delivery.completed', 'user.registered',
        ], array_map(fn (DomainEvent $e) => $e->type, $this->bus->published));

        $confirmed = $this->bus->ofType('reservation.confirmed')[0]->toArray();
        $this->assertTrue(Str::isUuid($confirmed['id']));
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $confirmed['occurred_at']);
        $this->assertSame(['reservation_id' => $this->reservation->id, 'user_id' => $this->client->id], $confirmed['data']);

        // Sem texto livre nem dados pessoais nos eventos.
        $cancelled = $this->bus->ofType('reservation.cancelled')[0];
        $this->assertSame('client_request', $cancelled->data['reason']);
        $this->assertArrayNotHasKey('comment', $cancelled->data);
        $this->assertSame(['user_id' => $this->client->id, 'role' => 'user'], $this->bus->ofType('user.registered')[0]->data);
        $this->assertSame('collection', $this->bus->ofType('delivery.completed')[0]->data['type']);
    }

    public function test_events_inside_a_rolled_back_transaction_are_not_published(): void
    {
        try {
            DB::transaction(function () {
                ReservationConfirmed::dispatch($this->reservation);
                throw new \RuntimeException('falhou');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame([], $this->bus->published);
    }

    public function test_router_sends_each_type_to_the_bound_consumers(): void
    {
        $router = app(EventRouter::class);

        // Como no diagrama: "publica:" → fila de eventos → quem está marcado "consome:".
        $this->assertSame(['notificacoes.alertar', 'reservas.pagamentos'], $router->consumersFor('payment.confirmed'));
        $this->assertSame(['notificacoes.alertar', 'web.tempo-real'], $router->consumersFor('reservation.confirmed'));
        $this->assertSame(
            ['notificacoes.alertar', 'logistica.reservas', 'pagamentos.anular-fatura', 'web.tempo-real'],
            $router->consumersFor('reservation.cancelled'),
        );
        $this->assertSame(
            ['notificacoes.alertar', 'logistica.reservas', 'pagamentos.falhar-pendentes', 'web.tempo-real'],
            $router->consumersFor('reservation.expired'),
        );
        $this->assertSame(['notificacoes.alertar', 'web.tempo-real'], $router->consumersFor('notification.created'));

        // O Alertar Utilizador consome todos os eventos.
        foreach (['payment.failed', 'delivery.completed', 'schedule.reservation_ending', 'user.registered'] as $type) {
            $this->assertSame(['notificacoes.alertar'], $router->consumersFor($type), $type);
        }
    }

    public function test_the_same_event_is_handled_only_once(): void
    {
        $this->app->instance(EventPublisher::class, app(SyncEventPublisher::class));
        $event = DomainEvent::make('reservation.expired', ['reservation_id' => $this->reservation->id, 'user_id' => $this->client->id]);

        // O RabbitMQ entrega "pelo menos uma vez": a mesma mensagem chega duas vezes.
        ProcessarEvento::dispatch('notificacoes.alertar', $event->toArray());
        ProcessarEvento::dispatch('notificacoes.alertar', $event->toArray());

        $this->assertSame(1, Notification::query()->count());
        $this->assertDatabaseHas('processed_events', [
            'event_id' => $event->id, 'consumer' => 'notificacoes.alertar', 'type' => 'reservation.expired',
        ]);
    }

    public function test_failed_handler_leaves_nothing_and_can_be_retried(): void
    {
        $event = DomainEvent::make('reservation.expired', ['reservation_id' => $this->reservation->id, 'user_id' => 999999]);

        try {
            // user_id inexistente: a FK de notifications falha dentro da transação.
            (new ProcessarEvento('notificacoes.alertar', $event->toArray()))->handle();
            $this->fail('Devia ter falhado.');
        } catch (QueryException) {
        }

        $this->assertDatabaseMissing('processed_events', ['event_id' => $event->id]);
        $this->assertSame(0, Notification::query()->count());
    }

    public function test_stable_ids_and_invalid_messages(): void
    {
        $this->assertSame(DomainEvent::stableId('a:1'), DomainEvent::stableId('a:1'));
        $this->assertNotSame(DomainEvent::stableId('a:1'), DomainEvent::stableId('a:2'));

        $event = DomainEvent::fromJson(DomainEvent::make('payment.failed', ['reservation_id' => 3])->toJson());
        $this->assertSame('payment.failed', $event->type);
        $this->assertSame(3, $event->int('reservation_id'));

        $this->expectException(InvalidArgumentException::class);
        DomainEvent::fromJson('{"type":"payment.failed"}');
    }

    public function test_publisher_binding_follows_the_driver(): void
    {
        $this->app->forgetInstance(EventPublisher::class);
        unset($this->app[EventPublisher::class]);
        $this->app->register(AppServiceProvider::class, true);

        config(['rabbitmq.driver' => 'sync']);
        $this->assertInstanceOf(SyncEventPublisher::class, app(EventPublisher::class));

        config(['rabbitmq.driver' => 'rabbitmq']);
        $this->assertInstanceOf(RabbitMqEventPublisher::class, app(EventPublisher::class));
    }
}
