<?php

namespace Tests\Feature\Notificacoes;

use App\Events\Logistica\DeliveryCompleted;
use App\Events\Pagamentos\DepositHoldLost;
use App\Events\Pagamentos\PaymentFailed;
use App\Events\Reservas\ReservationCancelled;
use App\Events\Reservas\ReservationCompleted;
use App\Events\Reservas\ReservationConfirmed;
use App\Events\Reservas\ReservationExpired;
use App\Events\Reservas\ReservationPickedUp;
use App\Listeners\Notificacoes\AlertarUtilizador;
use App\Models\Delivery;
use App\Models\Notification;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * "Alertar Utilizador": os eventos das reservas, pagamentos e entregas criam notificações.
 */
class AlertarUtilizadorTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private Reservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = User::factory()->create(['name' => 'João Silva']);
        $this->reservation = Reservation::factory()->create([
            'user_id' => $this->client->id,
            'status' => 'confirmed',
            'delivery_method' => 'delivery',
            'expires_at' => null,
        ]);
        ReservationItem::factory()->create([
            'reservation_id' => $this->reservation->id,
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-15',
        ]);
    }

    private function ref(): string
    {
        return '#'.str_pad((string) $this->reservation->id, 4, '0', STR_PAD_LEFT);
    }

    public function test_consumes_the_events_bound_to_its_queue(): void
    {
        $consumer = config('rabbitmq.consumers')['notificacoes.alertar'];

        $this->assertSame(AlertarUtilizador::class, $consumer['handler']);
        $this->assertSame(['#'], $consumer['bindings'], 'consome todos os eventos (diagrama de arquitetura)');
    }

    public function test_confirmed_reservation_notifies_client_and_assigned_staff(): void
    {
        $driver = User::factory()->staff()->create();
        $collector = User::factory()->staff()->create();
        Delivery::factory()->create([
            'reservations_id' => $this->reservation->id, 'staff_id' => $driver->id, 'type' => 'delivery',
            'is_delivered' => false, 'completed_at' => null, 'city' => 'Lagoa',
            // A BD guarda em UTC: 16:00 nos Açores (UTC−1 em dezembro) = 17:00 UTC.
            'scheduled_at' => Carbon::parse('2026-12-12 16:00', 'Atlantic/Azores')->utc(),
        ]);
        Delivery::factory()->create([
            'reservations_id' => $this->reservation->id, 'staff_id' => $collector->id, 'type' => 'collection',
            'is_delivered' => false, 'completed_at' => null, 'city' => 'Lagoa',
            'scheduled_at' => Carbon::parse('2026-12-15 10:00', 'Atlantic/Azores')->utc(),
        ]);
        // Sem colaborador atribuído: ninguém é avisado.
        Delivery::factory()->create(['reservations_id' => $this->reservation->id, 'staff_id' => null, 'is_delivered' => false]);

        ReservationConfirmed::dispatch($this->reservation);

        $this->assertDatabaseHas('notifications', [
            'users_id' => $this->client->id, 'reservations_id' => $this->reservation->id, 'type' => 'reservation',
            'title' => "Reserva {$this->ref()} confirmada",
            'message' => 'Pagamento recebido. A tua reserva de 12 a 15 dez está confirmada.',
        ]);
        $this->assertDatabaseHas('notifications', [
            'users_id' => $driver->id, 'type' => 'delivery', 'title' => 'Nova entrega atribuída',
            'message' => "Entrega {$this->ref()} · João Silva · 12 dez, 16:00 · Lagoa. Criada após confirmação do pagamento.",
        ]);
        $this->assertDatabaseHas('notifications', [
            'users_id' => $collector->id, 'type' => 'pickup', 'title' => 'Nova recolha atribuída',
        ]);
        $this->assertSame(3, Notification::query()->count());
    }

    public function test_cancelled_and_expired_reservations_notify_the_client(): void
    {
        ReservationCancelled::dispatch($this->reservation, 'Mudança de planos');
        ReservationExpired::dispatch($this->reservation);

        $this->assertDatabaseHas('notifications', [
            'users_id' => $this->client->id, 'type' => 'reservation', 'title' => "Reserva {$this->ref()} cancelada",
        ]);
        $this->assertDatabaseHas('notifications', [
            'users_id' => $this->client->id, 'type' => 'reservation', 'title' => "Reserva {$this->ref()} expirada",
        ]);
    }

    public function test_payment_problems_notify_the_client(): void
    {
        PaymentFailed::dispatch($this->reservation->id, 'mbway', 'Recusado');
        DepositHoldLost::dispatch($this->reservation->id, 300.0, 'card_declined');

        $this->assertDatabaseHas('notifications', [
            'users_id' => $this->client->id, 'type' => 'reservation', 'title' => 'Pagamento não concluído',
        ]);
        $this->assertDatabaseHas('notifications', [
            'users_id' => $this->client->id, 'type' => 'deposit', 'title' => 'Caução não cativada',
        ]);
        $this->assertStringContainsString('€300,00', Notification::query()->where('type', 'deposit')->value('message'));
    }

    public function test_completed_delivery_and_collection_notify_the_client(): void
    {
        $delivery = Delivery::factory()->create(['reservations_id' => $this->reservation->id, 'type' => 'delivery']);
        $collection = Delivery::factory()->create(['reservations_id' => $this->reservation->id, 'type' => 'collection']);

        DeliveryCompleted::dispatch($delivery);
        DeliveryCompleted::dispatch($collection);

        $this->assertDatabaseHas('notifications', ['users_id' => $this->client->id, 'title' => 'Equipamento entregue']);
        $this->assertDatabaseHas('notifications', ['users_id' => $this->client->id, 'title' => 'Equipamento recolhido']);
    }

    public function test_pickup_and_return_notify_the_team_except_who_registered_them(): void
    {
        $worker = User::factory()->staff()->create(['name' => 'Pedro Costa']);
        $colleague = User::factory()->staff()->create();
        $admin = User::factory()->admin()->create();

        ReservationPickedUp::dispatch($this->reservation, $worker->id);

        foreach ([$colleague, $admin] as $member) {
            $this->assertDatabaseHas('notifications', [
                'users_id' => $member->id, 'type' => 'reservation', 'title' => 'Levantamento registado',
                'message' => "Reserva {$this->ref()} · João Silva · devolve até 15 dez · por Pedro Costa.",
            ]);
        }
        $this->assertDatabaseMissing('notifications', ['users_id' => $worker->id, 'title' => 'Levantamento registado']);

        ReservationCompleted::dispatch($this->reservation, [
            'devolution_id' => 1, 'late_fee' => 0.0, 'damage_fee' => 40.0, 'deposit_retained_amount' => 40.0, 'amount_due' => 40.0, 'staff_id' => $worker->id,
        ]);

        $this->assertDatabaseHas('notifications', [
            'users_id' => $admin->id, 'type' => 'deposit', 'title' => 'Devolução registada',
            'message' => "Reserva {$this->ref()} · João Silva · danos 40,00 € · por Pedro Costa.",
        ]);
        $this->assertDatabaseMissing('notifications', ['users_id' => $worker->id, 'title' => 'Devolução registada']);
    }

    public function test_unknown_reservation_creates_nothing(): void
    {
        PaymentFailed::dispatch(999999, 'mbway');

        $this->assertSame(0, Notification::query()->count());
    }
}
