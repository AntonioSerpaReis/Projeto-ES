<?php

namespace Tests\Feature\Logistica;

use App\Contracts\PaymentGateway;
use App\Models\Delivery;
use App\Models\DepositSettlement;
use App\Models\Devolution;
use App\Models\DevolutionItem;
use App\Models\Equipment;
use App\Models\Maintenance;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use App\Services\Pagamentos\AcertoCaucaoService;
use App\Support\Pagamentos\RefundResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Armazém (logisticaopenapi_2.yaml): GET /movimentos, POST /reservas/{id}/levantamento e
 * POST /reservas/{id}/devolucao, com avarias, manutenção corretiva e o acerto da caução
 * (reservation.completed → pagamentos.acerto). O gateway de pagamentos é sempre mockado.
 */
class LevantamentosDevolucoesApiTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private Equipment $mixer;

    private Equipment $mics;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Atlantic/Azores']);
        $this->travelTo(Carbon::parse('2026-12-12 10:00', 'Atlantic/Azores'));
        $this->staff = User::factory()->staff()->create();
        $this->mixer = Equipment::factory()->create(['name' => 'Mesa de Mistura', 'daily_rate' => 20, 'stock_total' => 3]);
        $this->mics = Equipment::factory()->create(['name' => 'Kit Microfones', 'daily_rate' => 8, 'stock_total' => 4]);
    }

    /** Reserva de 12 a 15 dez (Mesa ×1 a 20 €, Microfones ×2 a 8 €: 36 €/dia). */
    private function reservation(string $status = 'confirmed', string $start = '2026-12-12', string $end = '2026-12-15', array $overrides = []): Reservation
    {
        $client = User::factory()->create(['name' => 'Ana Ribeiro']);
        $reservation = Reservation::factory()->create(array_replace([
            'user_id' => $client->id, 'status' => $status, 'delivery_method' => 'pickup', 'delivery_address' => null,
            'pickup_datetime' => Carbon::parse("{$start} 10:30", 'Atlantic/Azores')->utc(), 'expires_at' => null, 'total_amount' => 400,
        ], $overrides));

        foreach ([[$this->mixer, 1, 20], [$this->mics, 2, 8]] as [$equipment, $qty, $price]) {
            ReservationItem::factory()->create([
                'reservation_id' => $reservation->id, 'equipment_id' => $equipment->id, 'quantity' => $qty,
                'price_per_day' => $price, 'start_date' => $start, 'end_date' => $end,
            ]);
        }

        return $reservation;
    }

    /** Equipamento com o cliente: aluguer ativo e reserva `in_progress`. */
    private function withClient(string $start = '2026-12-09', string $end = '2026-12-12'): array
    {
        $reservation = $this->reservation('in_progress', $start, $end);
        $rental = Rental::factory()->create([
            'reservation_id' => $reservation->id, 'staff_id' => $this->staff->id, 'status' => 'active',
            'picked_up_at' => Carbon::parse("{$start} 10:00", 'Atlantic/Azores')->utc(),
        ]);

        return [$reservation, $rental];
    }

    private function cardDeposit(Reservation $reservation, float $amount = 100): Payment
    {
        Payment::factory()->create([
            'reservations_id' => $reservation->id, 'type' => 'payment', 'amount' => 300, 'status' => 'completed',
            'payment_method' => 'credit_card', 'transaction_reference' => 'pi_payment',
        ]);

        return Payment::factory()->create([
            'reservations_id' => $reservation->id, 'type' => 'deposit', 'amount' => $amount, 'status' => 'completed',
            'payment_method' => 'credit_card', 'transaction_reference' => 'pi_hold', 'authorized_at' => now(),
            'gateway_customer_id' => 'cus_1', 'gateway_payment_method_id' => 'pm_1',
        ]);
    }

    private function allGood(): array
    {
        return [
            ['equipment_id' => $this->mixer->id, 'quantity' => 1, 'condition_status' => 'good'],
            ['equipment_id' => $this->mics->id, 'quantity' => 2, 'condition_status' => 'good'],
        ];
    }

    /** NIF válido (dígito de controlo certo) e único por reserva, gravado na conta do cliente. */
    private function clientNif(Reservation $reservation): string
    {
        $base = '2'.str_pad((string) $reservation->id, 7, '0', STR_PAD_LEFT);
        $sum = 0;
        foreach (str_split($base) as $i => $digit) {
            $sum += (int) $digit * (9 - $i);
        }
        $check = 11 - $sum % 11;
        $nif = $base.($check >= 10 ? 0 : $check);
        User::query()->whereKey($reservation->user_id)->update(['nif' => $nif]);

        return $nif;
    }

    private function pickupPayload(Reservation $reservation, bool $allChecked = true): array
    {
        return [
            'client_nif' => $this->clientNif($reservation),
            'items_verification' => [
                ['equipment_id' => $this->mixer->id, 'checked' => true],
                ['equipment_id' => $this->mics->id, 'checked' => $allChecked],
            ],
            'id_document_type' => 'cc',
            'id_document_number' => '12345678 9 ZZ1',
            'pickup_notes' => 'Acessórios entregues.',
        ];
    }

    // ---------- Autorização ----------

    public function test_routes_require_authentication_and_staff_role(): void
    {
        $reservation = $this->reservation();

        $this->getJson('/api/v1/movimentos')->assertUnauthorized();
        $this->postJson("/api/v1/reservas/{$reservation->id}/levantamento", [])->assertUnauthorized();
        $this->postJson("/api/v1/reservas/{$reservation->id}/devolucao", [])->assertUnauthorized();

        $client = User::factory()->create();
        $this->actingAs($client)->getJson('/api/v1/movimentos')->assertForbidden();
        $this->actingAs($client)->postJson("/api/v1/reservas/{$reservation->id}/levantamento", $this->pickupPayload($reservation))->assertForbidden();
        $this->actingAs($client)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => $this->allGood()])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->getJson('/api/v1/movimentos')->assertOk();
    }

    // ---------- Levantamento ----------

    public function test_staff_registers_a_pickup(): void
    {
        $reservation = $this->reservation();

        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/levantamento", $this->pickupPayload($reservation))
            ->assertOk()
            ->assertJsonPath('message', 'Levantamento registado com sucesso.')
            ->assertJsonPath('rental.reservation_id', $reservation->id)
            ->assertJsonPath('rental.staff_id', $this->staff->id)
            ->assertJsonPath('rental.status', 'active')
            ->assertJsonPath('rental.id_document_type', 'cc')
            ->assertJsonPath('rental.id_document_number', '12345678 9 ZZ1')
            ->assertJsonPath('rental.pickup_notes', 'Acessórios entregues.')
            ->assertJsonStructure(['rental' => ['id', 'picked_up_at', 'created_at', 'updated_at']]);

        $this->assertSame('in_progress', $reservation->fresh()->status);
        $this->assertDatabaseHas('notifications', ['users_id' => $reservation->user_id, 'type' => 'pickup', 'title' => 'Equipamento levantado']);
    }

    public function test_pickup_requires_every_item_checked_and_valid_data(): void
    {
        $reservation = $this->reservation();

        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/levantamento", $this->pickupPayload($reservation, allChecked: false))
            ->assertUnprocessable()->assertJsonValidationErrors('items_verification');

        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/levantamento", ['id_document_type' => 'bi'])
            ->assertUnprocessable()->assertJsonValidationErrors(['items_verification', 'id_document_type', 'id_document_number', 'client_nif']);

        // NIF só com 9 algarismos e dígito de controlo; n.º do CC no formato do cartão.
        foreach (['12345', '1234567890', '123456780', 'abcdefghi'] as $nif) {
            $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/levantamento", ['client_nif' => $nif] + $this->pickupPayload($reservation))
                ->assertUnprocessable()->assertJsonValidationErrors('client_nif');
        }
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/levantamento", ['id_document_number' => 'qualquer coisa'] + $this->pickupPayload($reservation))
            ->assertUnprocessable()->assertJsonValidationErrors('id_document_number');

        // NIF válido mas de outra pessoa: não é o da conta.
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/levantamento", ['client_nif' => '501 964 843'] + $this->pickupPayload($reservation))
            ->assertUnprocessable()
            ->assertJsonPath('errors.client_nif.0', 'O NIF não corresponde ao da conta de Ana Ribeiro. Confirma a identidade do cliente.');

        $this->assertSame('confirmed', $reservation->fresh()->status);
        $this->assertDatabaseCount('rentals', 0);
    }

    public function test_pickup_is_refused_twice_for_unpaid_future_or_delivery_reservations_and_404_when_missing(): void
    {
        $reservation = $this->reservation();
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/levantamento", $this->pickupPayload($reservation))->assertOk();
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/levantamento", $this->pickupPayload($reservation))
            ->assertUnprocessable()->assertJsonValidationErrors(['reservation' => 'já foi levantado']);

        foreach ([
            $this->reservation('pending'),
            $this->reservation('cancelled'),
            $this->reservation('confirmed', '2026-12-14', '2026-12-16'),
            $this->reservation('confirmed', overrides: ['delivery_method' => 'delivery', 'pickup_datetime' => null]),
        ] as $refused) {
            $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$refused->id}/levantamento", $this->pickupPayload($refused))
                ->assertUnprocessable()->assertJsonValidationErrors('reservation');
        }

        $this->actingAs($this->staff)->postJson('/api/v1/reservas/999999/levantamento', $this->pickupPayload($reservation))->assertNotFound();
    }

    // ---------- Movimentos ----------

    public function test_daily_movements_list_pickups_and_returns_with_metrics(): void
    {
        $toPickUp = $this->reservation();
        $pickedUp = $this->reservation('in_progress');
        Rental::factory()->create(['reservation_id' => $pickedUp->id, 'staff_id' => $this->staff->id, 'status' => 'active']);
        $this->reservation('confirmed', '2026-12-13', '2026-12-14'); // amanhã: não aparece hoje

        [$dueToday] = $this->withClient('2026-12-09', '2026-12-12');
        [$overdue] = $this->withClient('2026-12-05', '2026-12-10');
        $this->withClient('2026-12-10', '2026-12-20'); // ainda a decorrer: não aparece

        // Recolha feita pela carrinha: por conferir, mesmo que o fim seja depois.
        [$collected] = $this->withClient('2026-12-10', '2026-12-20');
        Delivery::factory()->create([
            'reservations_id' => $collected->id, 'staff_id' => $this->staff->id, 'type' => Delivery::TYPE_COLLECTION,
            'is_delivered' => true, 'completed_at' => now()->subHour(), 'scheduled_at' => now()->subHours(2),
        ]);

        [$oldReservation, $oldRental] = $this->withClient('2026-12-01', '2026-12-03');
        $old = Devolution::factory()->create(['rental_id' => $oldRental->id, 'staff_id' => $this->staff->id]);
        DevolutionItem::factory()->create(['devolutions_id' => $old->id, 'equipment_id' => $this->mics->id, 'condition_status' => 'damaged']);
        $oldReservation->update(['status' => 'completed']);

        $response = $this->actingAs($this->staff)->getJson('/api/v1/movimentos')->assertOk()
            ->assertJsonPath('date', '2026-12-12')
            ->assertJsonPath('metrics.pickups_today', 2)
            ->assertJsonPath('metrics.pickups_completed', 1)
            ->assertJsonPath('metrics.returns_today', 3)
            ->assertJsonPath('metrics.overdue', 1)
            ->assertJsonPath('metrics.damages_reported_month', 1);

        $pickups = collect($response->json('levantamentos_hoje'))->keyBy('reservation_id');
        $this->assertSame('pending', $pickups[$toPickUp->id]['status']);
        $this->assertSame('picked_up', $pickups[$pickedUp->id]['status']);
        $this->assertSame('Ana Ribeiro', $pickups[$toPickUp->id]['client_name']);
        $this->assertSame('Mesa de Mistura ×1 · Kit Microfones ×2', $pickups[$toPickUp->id]['equipment_summary']);
        $this->assertSame('#'.str_pad((string) $toPickUp->id, 4, '0', STR_PAD_LEFT), $pickups[$toPickUp->id]['reference']);

        $returns = collect($response->json('devolucoes_hoje'));
        $this->assertSame($overdue->id, $returns->first()['reservation_id']); // em atraso primeiro
        $byId = $returns->keyBy('reservation_id');
        $this->assertSame(['overdue', '2026-12-10'], [$byId[$overdue->id]['status'], $byId[$overdue->id]['end_date']]);
        $this->assertSame('due', $byId[$dueToday->id]['status']);
        $this->assertTrue($byId[$collected->id]['collected']);
        $this->assertArrayHasKey('rental_id', $byId[$dueToday->id]);

        $this->actingAs($this->staff)->getJson('/api/v1/movimentos?date=2026-12-13')->assertOk()->assertJsonPath('metrics.pickups_today', 1);
        $this->actingAs($this->staff)->getJson('/api/v1/movimentos?date=13-12-2026')->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    // ---------- Devolução ----------

    public function test_return_without_damage_releases_the_card_deposit(): void
    {
        [$reservation, $rental] = $this->withClient();
        $this->cardDeposit($reservation);

        $this->mock(PaymentGateway::class, function (MockInterface $m) {
            $m->shouldReceive('releaseDeposit')->once()->with('credit_card', 'pi_hold');
        });

        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => $this->allGood()])
            ->assertOk()
            ->assertJsonPath('message', 'Devolução registada com sucesso.')
            ->assertJsonPath('devolution.rental_id', $rental->id)
            ->assertJsonPath('devolution.late_fee', 0)
            ->assertJsonPath('devolution.damage_fee', null)
            ->assertJsonPath('devolution.deposit_returned', true)
            ->assertJsonPath('devolution.deposit_retained_amount', null)
            ->assertJsonCount(2, 'devolution.items')
            ->assertJsonPath('devolution.items.0.condition_status', 'good');

        $this->assertSame('completed', $reservation->fresh()->status);
        $this->assertSame('returned', $rental->fresh()->status);
        $this->assertSame('refunded', Payment::query()->where('reservations_id', $reservation->id)->where('type', 'deposit')->value('status'));
        $this->assertDatabaseHas('notifications', ['users_id' => $reservation->user_id, 'type' => 'deposit']);
        $this->assertDatabaseCount('maintenances', 0);
    }

    public function test_damage_with_photo_opens_maintenance_and_captures_part_of_the_deposit(): void
    {
        Storage::fake(config('media-library.disk_name'));
        // Aluguer até 11 dez, devolvido a 12: 1 dia de atraso × 36 €/dia = 36 € (a taxa que o Staff aplica).
        [$reservation] = $this->withClient('2026-12-08', '2026-12-11');
        $this->cardDeposit($reservation, 100);

        $gateway = $this->mock(PaymentGateway::class, function (MockInterface $m) {
            $m->shouldNotReceive('captureDeposit');
            $m->shouldNotReceive('chargeSavedCard');
        });

        $response = $this->actingAs($this->staff)->post("/api/v1/reservas/{$reservation->id}/devolucao", [
            'items' => [
                ['equipment_id' => $this->mixer->id, 'quantity' => 1, 'condition_status' => 'good'],
                ['equipment_id' => $this->mics->id, 'quantity' => 1, 'condition_status' => 'good'],
                [
                    'equipment_id' => $this->mics->id, 'quantity' => 1, 'condition_status' => 'damaged',
                    'damage_type' => 'Microfone sem sinal', 'damage_notes' => 'O microfone n.º 2 deixou de emitir sinal.',
                    'severity' => 'medium', 'send_to_maintenance' => '1',
                    'damage_photos' => [UploadedFile::fake()->image('mic.jpg')],
                ],
            ],
            'late_fee' => 36,
            'damage_fee' => 40,
        ], ['Accept' => 'application/json'])->assertOk();

        $response->assertJsonPath('devolution.late_fee', 36)
            ->assertJsonPath('devolution.damage_fee', 40)
            ->assertJsonPath('devolution.deposit_returned', true)
            ->assertJsonPath('devolution.deposit_retained_amount', 76)
            ->assertJsonPath('devolution.items.2.condition_status', 'damaged')
            ->assertJsonPath('devolution.items.2.severity', 'medium');

        $item = DevolutionItem::query()->where('condition_status', 'damaged')->firstOrFail();
        $this->assertNotNull($item->damage_photo_url);
        $this->assertCount(1, $item->getMedia(DevolutionItem::PHOTOS_COLLECTION));

        $maintenance = Maintenance::query()->sole();
        $this->assertSame([$this->mics->id, 1, 'corrective', 'in_progress', $this->staff->id], [
            (int) $maintenance->equipment_id, $maintenance->quantity, $maintenance->type, $maintenance->status, (int) $maintenance->staff_id,
        ]);
        $this->assertStringContainsString('Microfone sem sinal', $maintenance->description);

        // Nada é capturado já: o cliente tem 48 h para contestar (danos de 40 € ≤ 50 % da caução: sem Admin).
        $settlement = DepositSettlement::query()->where('reservations_id', $reservation->id)->sole();
        $this->assertSame(['proposed', 76.0], [$settlement->status, $settlement->amountDue()]);
        $this->assertTrue($settlement->contest_deadline->between(now()->addHours(47), now()->addHours(49)));
        $this->assertNull(Payment::query()->where('reservations_id', $reservation->id)->where('type', 'deposit')->value('captured_at'));

        // Fim do prazo sem contestação: captura 76 € da cativação e liberta o resto.
        $gateway->shouldReceive('captureDeposit')->once()->with('credit_card', 'pi_hold', 76.0);
        $this->travel(49)->hours();
        $this->assertSame(1, app(AcertoCaucaoService::class)->settleDue());

        $this->assertSame(['settled', 76.0, 24.0, 0.0], [
            $settlement->fresh()->status, (float) $settlement->fresh()->charged, (float) $settlement->fresh()->returned, (float) $settlement->fresh()->outstanding,
        ]);
        $this->assertNotNull(Payment::query()->where('reservations_id', $reservation->id)->where('type', 'deposit')->value('captured_at'));
    }

    public function test_damage_above_the_deposit_needs_the_admin_and_the_excess_is_never_charged_to_the_card(): void
    {
        $admin = User::factory()->admin()->create();
        [$reservation] = $this->withClient();
        $this->cardDeposit($reservation, 100);

        $gateway = $this->mock(PaymentGateway::class, function (MockInterface $m) {
            $m->shouldNotReceive('captureDeposit');
            $m->shouldNotReceive('chargeSavedCard');
        });

        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", [
            'items' => [
                ['equipment_id' => $this->mixer->id, 'quantity' => 1, 'condition_status' => 'damaged', 'damage_type' => 'Dano físico', 'severity' => 'high', 'damage_notes' => 'Tampa partida.', 'damage_photo_url' => 'https://exemplo.pt/mesa.jpg'],
                ['equipment_id' => $this->mics->id, 'quantity' => 2, 'condition_status' => 'good'],
            ],
            'damage_fee' => 150,
            // valores do browser ignorados: o servidor calcula o retido
            'deposit_returned' => true,
            'deposit_retained_amount' => 0,
        ])->assertOk()
            ->assertJsonPath('devolution.deposit_returned', false)
            ->assertJsonPath('devolution.deposit_retained_amount', 100);

        // 150 € de danos > 50 % da caução: o Admin revê antes de o cliente ser avisado.
        $settlement = DepositSettlement::query()->where('reservations_id', $reservation->id)->sole();
        $this->assertSame('review', $settlement->status);
        $this->assertNull($settlement->contest_deadline);

        app(AcertoCaucaoService::class)->decide($settlement, $admin, 0, 150, null);
        $this->assertSame('proposed', $settlement->fresh()->status);

        $gateway->shouldReceive('captureDeposit')->once()->with('credit_card', 'pi_hold', 100.0);
        $this->travel(49)->hours();
        app(AcertoCaucaoService::class)->settleDue();

        $this->assertSame([100.0, 50.0], [(float) $settlement->fresh()->charged, (float) $settlement->fresh()->outstanding]);
        $this->assertDatabaseMissing('payments', ['reservations_id' => $reservation->id, 'amount' => 50]);
    }

    public function test_paid_deposit_is_partly_refunded_and_the_excess_is_left_outstanding_for_the_admin(): void
    {
        $admin = User::factory()->admin()->create();
        // 1 dia de atraso (36 €/dia): o Staff baixa a taxa para 30 €, por isso não passa pelo Admin.
        [$reservation] = $this->withClient('2026-12-08', '2026-12-11');
        foreach (['payment' => 300, 'deposit' => 100] as $type => $amount) {
            Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => $type, 'amount' => $amount, 'status' => 'completed', 'payment_method' => 'mbway', 'transaction_reference' => '555']);
        }

        // 1.º: taxa de 30 € → reembolsa 70 €.
        $this->mock(PaymentGateway::class, function (MockInterface $m) {
            $m->shouldReceive('refund')->once()->with('mbway', '555', 70.0, \Mockery::type('string'))->andReturn(new RefundResult(RefundResult::COMPLETED, 'rf_1'));
        });

        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => $this->allGood(), 'late_fee' => 30])->assertOk();
        $this->assertDatabaseMissing('payments', ['reservations_id' => $reservation->id, 'type' => 'refund']);

        $this->travel(49)->hours();
        app(AcertoCaucaoService::class)->settleDue();
        $this->travel(-49)->hours();

        $this->assertDatabaseHas('payments', ['reservations_id' => $reservation->id, 'type' => 'refund', 'amount' => 70, 'status' => 'completed']);
        $this->assertDatabaseMissing('notifications', ['users_id' => $admin->id, 'title' => 'Valor em dívida']);

        // 2.º: danos de 250 € sem cartão guardado → retém os 100 € e ficam 150 € em dívida.
        [$other] = $this->withClient();
        Payment::factory()->create(['reservations_id' => $other->id, 'type' => 'deposit', 'amount' => 100, 'status' => 'completed', 'payment_method' => 'reference', 'transaction_reference' => '777']);

        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$other->id}/devolucao", [
            'items' => [
                ['equipment_id' => $this->mixer->id, 'quantity' => 1, 'condition_status' => 'damaged', 'damage_type' => 'Peça em falta', 'damage_notes' => 'Falta a fonte.', 'damage_photo_url' => 'https://exemplo.pt/mesa.jpg'],
                ['equipment_id' => $this->mics->id, 'quantity' => 2, 'condition_status' => 'good'],
            ],
            'damage_fee' => 250,
        ])->assertOk()->assertJsonPath('devolution.deposit_retained_amount', 100);

        // Contestado e mantido pelo Admin: a decisão fecha o acerto logo.
        $settlement = DepositSettlement::query()->where('reservations_id', $other->id)->sole();
        app(AcertoCaucaoService::class)->decide($settlement, $admin, 0, 250, null);
        app(AcertoCaucaoService::class)->contest($settlement->fresh(), 'A mesa já vinha sem a fonte.');
        app(AcertoCaucaoService::class)->decide($settlement->fresh(), $admin, 0, 250, 'A fonte constava na lista do levantamento.');
        $this->assertSame(['settled', 150.0], [$settlement->fresh()->status, (float) $settlement->fresh()->outstanding]);

        $this->assertDatabaseMissing('payments', ['reservations_id' => $other->id, 'type' => 'refund']);
        $debt = Notification::query()->where('users_id', $admin->id)->where('title', 'Valor em dívida')->sole();
        $this->assertStringContainsString('150,00 €', $debt->message);
        $this->assertDatabaseMissing('notifications', ['users_id' => $this->staff->id, 'title' => 'Valor em dívida']);
    }

    public function test_return_validation_and_state_errors(): void
    {
        [$reservation] = $this->withClient();

        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('items');

        // avaria sem tipo
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => [
            ['equipment_id' => $this->mixer->id, 'quantity' => 1, 'condition_status' => 'damaged'],
            ['equipment_id' => $this->mics->id, 'quantity' => 2, 'condition_status' => 'good'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('items.0.damage_type');

        // danos cobrados sem avaria marcada, ou com avaria sem descrição nem fotografia
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => $this->allGood(), 'damage_fee' => 50])
            ->assertUnprocessable()->assertJsonValidationErrors('damage_fee');
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['damage_fee' => 50, 'items' => [
            ['equipment_id' => $this->mixer->id, 'quantity' => 1, 'condition_status' => 'damaged', 'damage_type' => 'Dano físico'],
            ['equipment_id' => $this->mics->id, 'quantity' => 2, 'condition_status' => 'good'],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['items.0.damage_notes', 'items.0.damage_photos']);

        // faltam unidades
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => [
            ['equipment_id' => $this->mixer->id, 'quantity' => 1, 'condition_status' => 'good'],
            ['equipment_id' => $this->mics->id, 'quantity' => 1, 'condition_status' => 'good'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('items');

        // data no futuro
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => $this->allGood(), 'returned_at' => now()->addDay()->toIso8601String()])
            ->assertUnprocessable()->assertJsonValidationErrors('returned_at');

        $this->assertSame('in_progress', $reservation->fresh()->status);

        // já devolvida
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => $this->allGood()])->assertOk();
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => $this->allGood()])
            ->assertUnprocessable()->assertJsonValidationErrors(['reservation' => 'já foi registada']);

        // por levantar (sem aluguer) e inexistente
        $notPickedUp = $this->reservation();
        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$notPickedUp->id}/devolucao", ['items' => $this->allGood()])->assertNotFound();
        $this->actingAs($this->staff)->postJson('/api/v1/reservas/999999/devolucao', ['items' => $this->allGood()])->assertNotFound();
    }

    public function test_late_fee_above_the_computed_one_goes_to_the_admin_before_the_client(): void
    {
        // Devolvido no último dia (sem atraso): a taxa calculada é 0 €, mas o Staff põe 300 €.
        [$reservation] = $this->withClient();
        $this->cardDeposit($reservation, 100);
        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldNotReceive('captureDeposit'));

        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => $this->allGood(), 'late_fee' => 300])
            ->assertOk()
            ->assertJsonPath('devolution.late_fee', 300);

        $settlement = DepositSettlement::query()->where('reservations_id', $reservation->id)->sole();
        $this->assertSame(['review', 300.0], [$settlement->status, (float) $settlement->late_fee]);
        $this->assertNull($settlement->contest_deadline); // o prazo do cliente só começa depois de o Admin aprovar

        // O cliente ainda não vê nada para pagar; o Admin vê a taxa calculada ao lado da do Staff.
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->getJson('/api/v1/admin/acertos?status=review')
            ->assertOk()
            ->assertJsonPath('data.0.suggested_late_fee', 0)
            ->assertJsonPath('data.0.late_fee', 300);
    }

    public function test_late_fee_equal_to_the_computed_one_goes_straight_to_the_client(): void
    {
        [$reservation] = $this->withClient('2026-12-07', '2026-12-10'); // 2 dias de atraso × 36 € = 72 €
        $this->cardDeposit($reservation, 100);
        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldNotReceive('captureDeposit'));

        $this->actingAs($this->staff)->postJson("/api/v1/reservas/{$reservation->id}/devolucao", ['items' => $this->allGood(), 'late_fee' => 72])->assertOk();

        $settlement = DepositSettlement::query()->where('reservations_id', $reservation->id)->sole();
        $this->assertSame(['proposed', 72.0], [$settlement->status, (float) $settlement->late_fee]);
        $this->assertNotNull($settlement->contest_deadline);
    }
}
