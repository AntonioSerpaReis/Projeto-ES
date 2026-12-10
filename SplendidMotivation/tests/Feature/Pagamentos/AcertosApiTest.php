<?php

namespace Tests\Feature\Pagamentos;

use App\Contracts\PaymentGateway;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Models\DepositSettlement;
use App\Models\Devolution;
use App\Models\DevolutionItem;
use App\Models\Equipment;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Pagamentos\AcertoCaucaoService;
use App\Services\Pagamentos\PagamentoService;
use App\Services\Reservas\ReservaService;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use App\Support\Pagamentos\WebhookNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Acerto da caução (pagamentosopenapi_1.yaml): GET /acertos/{id}, POST /acertos/{id}/contestacao,
 * POST /acertos/{id}/pagamento, GET /admin/acertos e POST /admin/acertos/{id}/decisao.
 */
class AcertosApiTest extends TestCase
{
    use RefreshDatabase;

    private const FIELDS = [
        'reservation_id', 'order_reference', 'status', 'payment_method', 'payment_method_label', 'deposit', 'late_fee', 'damage_fee',
        'amount_due', 'from_deposit', 'excess', 'proposed_late_fee', 'proposed_damage_fee', 'contest_deadline', 'can_contest',
        'dispute_reason', 'disputed_at', 'decision_note', 'decided_at', 'charged', 'returned', 'outstanding', 'outstanding_paid',
        'settled_at', 'damages', 'created_at',
    ];

    private User $client;

    private Reservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = User::factory()->create(['name' => 'Rui Costa']);
        $this->reservation = Reservation::factory()->create(['user_id' => $this->client->id, 'status' => 'completed']);
        Payment::factory()->create([
            'reservations_id' => $this->reservation->id, 'type' => 'deposit', 'amount' => 100, 'status' => 'completed',
            'payment_method' => 'credit_card', 'transaction_reference' => 'pi_hold', 'card_brand' => 'visa', 'card_last4' => '4242',
            'gateway_customer_id' => 'cus_1', 'gateway_payment_method_id' => 'pm_1', 'authorized_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function settlement(array $overrides = []): DepositSettlement
    {
        return DepositSettlement::query()->create(array_merge([
            'reservations_id' => $this->reservation->id, 'user_id' => $this->client->id, 'status' => 'proposed',
            'payment_method' => 'credit_card', 'deposit' => 100, 'proposed_late_fee' => 30, 'proposed_damage_fee' => 40,
            'late_fee' => 30, 'damage_fee' => 40, 'contest_deadline' => now()->addHours(48),
        ], $overrides));
    }

    private function withDamage(): void
    {
        $equipment = Equipment::factory()->create(['name' => 'Painel LED']);
        $rental = Rental::factory()->create(['reservation_id' => $this->reservation->id, 'status' => 'returned']);
        $devolution = Devolution::factory()->create(['rental_id' => $rental->id]);
        DevolutionItem::factory()->create([
            'devolutions_id' => $devolution->id, 'equipment_id' => $equipment->id, 'quantity' => 1, 'condition_status' => 'damaged',
            'damage_type' => 'Ecrã partido', 'damage_notes' => 'Canto inferior partido.', 'severity' => 'high',
            'damage_photo_url' => 'https://exemplo.pt/painel.jpg',
        ]);
    }

    // ---------- GET /acertos/{id} ----------

    public function test_client_sees_the_settlement_with_the_damages_and_photos(): void
    {
        $this->withDamage();
        $this->settlement();

        $this->actingAs($this->client)->getJson("/api/v1/acertos/{$this->reservation->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => self::FIELDS])
            ->assertJsonPath('data.status', 'proposed')
            ->assertJsonPath('data.amount_due', 70)
            ->assertJsonPath('data.from_deposit', 70)
            ->assertJsonPath('data.excess', 0)
            ->assertJsonPath('data.can_contest', true)
            ->assertJsonPath('data.payment_method_label', 'Visa •••• 4242')
            ->assertJsonPath('data.damages.0.equipment_name', 'Painel LED')
            ->assertJsonPath('data.damages.0.notes', 'Canto inferior partido.')
            ->assertJsonPath('data.damages.0.photos', ['https://exemplo.pt/painel.jpg']);
    }

    public function test_show_errors(): void
    {
        $this->getJson("/api/v1/acertos/{$this->reservation->id}")->assertUnauthorized();
        $this->actingAs($this->client)->getJson("/api/v1/acertos/{$this->reservation->id}")->assertNotFound();

        $this->settlement();
        $this->actingAs(User::factory()->create())->getJson("/api/v1/acertos/{$this->reservation->id}")->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->getJson("/api/v1/acertos/{$this->reservation->id}")->assertForbidden();
    }

    // ---------- POST /acertos/{id}/contestacao ----------

    public function test_client_contests_within_the_deadline(): void
    {
        $admin = User::factory()->admin()->create();
        $this->settlement();

        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/contestacao", ['reason' => 'O risco já existia no levantamento.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'disputed')
            ->assertJsonPath('data.can_contest', false)
            ->assertJsonPath('data.dispute_reason', 'O risco já existia no levantamento.');

        $this->assertDatabaseHas('notifications', ['users_id' => $admin->id, 'title' => 'Acerto contestado']);
        // O Admin vê quem contestou.
        $this->assertStringStartsWith('O cliente Rui Costa contestou', Notification::query()->where('users_id', $admin->id)->where('title', 'Acerto contestado')->value('message'));

        // Contestado: o job do fim do prazo não lhe toca.
        $this->travel(49)->hours();
        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldNotReceive('captureDeposit'));
        app(AcertoCaucaoService::class)->settleDue();
        $this->assertSame('disputed', DepositSettlement::query()->value('status'));
    }

    public function test_contest_errors(): void
    {
        $this->settlement(['contest_deadline' => now()->subMinute()]);

        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/contestacao", ['reason' => 'curto'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/contestacao", ['reason' => 'Fora do prazo para contestar.'])
            ->assertStatus(409)->assertJsonPath('message', 'O prazo para contestar este acerto já terminou.');

        DepositSettlement::query()->update(['status' => 'review', 'contest_deadline' => null]);
        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/contestacao", ['reason' => 'Ainda está a ser revisto.'])
            ->assertStatus(409);
    }

    // ---------- POST /acertos/{id}/pagamento ----------

    public function test_client_pays_the_outstanding_amount_by_card(): void
    {
        $this->settlement(['status' => 'settled', 'damage_fee' => 150, 'late_fee' => 0, 'charged' => 100, 'outstanding' => 50, 'settled_at' => now()]);

        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldReceive('charge')->once()
            ->withArgs(fn (PaymentCharge $c) => $c->amount === 50.0 && $c->deposit === 0.0 && $c->cardToken === 'pm_card_visa' && $c->gatewayCustomerId === null)
            ->andReturn(new PaymentResult(PaymentResult::COMPLETED, 'pi_divida', cardBrand: 'visa', cardLast4: '4242')));

        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/pagamento", [
            'payment_method' => 'credit_card', 'card_token' => 'pm_card_visa',
        ])->assertOk()
            ->assertJsonPath('message', 'Pagamento recebido. Obrigado!')
            ->assertJsonPath('payment.type', 'damage')
            ->assertJsonPath('payment.status', 'completed')
            ->assertJsonPath('data.outstanding_paid', true);

        // Já pago: nada mais a pagar.
        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/pagamento", [
            'payment_method' => 'credit_card', 'card_token' => 'pm_card_visa',
        ])->assertStatus(409);
    }

    public function test_multibanco_debt_is_paid_by_the_webhook_without_touching_the_reservation(): void
    {
        $this->settlement(['status' => 'settled', 'charged' => 100, 'outstanding' => 50, 'settled_at' => now()]);
        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldReceive('charge')->once()->andReturn(
            new PaymentResult(PaymentResult::PENDING, 'mb_1', multibanco: ['entity' => '12345', 'reference' => '123 456 789', 'amount' => 50.0]),
        ));

        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/pagamento", ['payment_method' => 'reference'])
            ->assertOk()
            ->assertJsonPath('multibanco.reference', '123 456 789')
            ->assertJsonPath('data.outstanding_paid', false);

        // Segundo pedido com a referência por pagar: recusado.
        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/pagamento", ['payment_method' => 'reference'])
            ->assertStatus(409);

        app(PagamentoService::class)->handleWebhook(new WebhookNotification('eupago', 'ev-1', WebhookNotification::SUCCEEDED, $this->reservation->id, 'trid-1', 50.0));

        $this->assertNotNull(DepositSettlement::query()->value('outstanding_paid_at'));
        $this->assertDatabaseHas('payments', ['reservations_id' => $this->reservation->id, 'type' => 'damage', 'status' => 'completed', 'transaction_reference' => 'trid-1']);
        $this->assertSame('completed', $this->reservation->fresh()->status);
        $this->assertDatabaseCount('bills', 0);
    }

    public function test_pay_errors(): void
    {
        $this->settlement(); // ainda sem acerto feito: nada em dívida
        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldReceive('charge')->andThrow(new PaymentGatewayException('down')));

        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/pagamento", ['payment_method' => 'credit_card'])
            ->assertUnprocessable()->assertJsonValidationErrors('card_token');
        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/pagamento", ['payment_method' => 'reference'])
            ->assertStatus(409);

        DepositSettlement::query()->update(['status' => 'settled', 'outstanding' => 50]);
        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/pagamento", ['payment_method' => 'reference'])
            ->assertStatus(503);
        $this->assertDatabaseHas('payments', ['type' => 'damage', 'status' => 'failed']);
    }

    // ---------- Acesso: só o dono do acerto contesta ou paga ----------

    public function test_contest_and_pay_require_login(): void
    {
        $this->settlement();

        $this->postJson("/api/v1/acertos/{$this->reservation->id}/contestacao", ['reason' => 'O equipamento já vinha riscado.'])
            ->assertUnauthorized();
        $this->postJson("/api/v1/acertos/{$this->reservation->id}/pagamento", ['payment_method' => 'reference'])
            ->assertUnauthorized();
    }

    public function test_another_client_cannot_contest_or_pay_the_settlement(): void
    {
        $this->settlement(['status' => 'settled', 'outstanding' => 50]);
        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldNotReceive('charge'));
        $other = User::factory()->create();

        $this->actingAs($other)->postJson("/api/v1/acertos/{$this->reservation->id}/contestacao", ['reason' => 'O equipamento já vinha riscado.'])
            ->assertForbidden();
        $this->actingAs($other)->postJson("/api/v1/acertos/{$this->reservation->id}/pagamento", ['payment_method' => 'reference'])
            ->assertForbidden();

        // Nada mudou: o acerto continua igual e não se criou nenhum pagamento.
        $this->assertDatabaseHas('deposit_settlements', ['reservations_id' => $this->reservation->id, 'status' => 'settled', 'dispute_reason' => null]);
        $this->assertDatabaseMissing('payments', ['type' => 'damage']);
    }

    public function test_staff_and_admin_cannot_contest_or_pay(): void
    {
        $this->settlement(['status' => 'settled', 'outstanding' => 50]);

        foreach ([User::factory()->staff()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->postJson("/api/v1/acertos/{$this->reservation->id}/contestacao", ['reason' => 'O equipamento já vinha riscado.'])
                ->assertForbidden();
            $this->actingAs($user)->postJson("/api/v1/acertos/{$this->reservation->id}/pagamento", ['payment_method' => 'reference'])
                ->assertForbidden();
        }
    }

    public function test_contest_and_pay_without_a_settlement_give_404(): void
    {
        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/contestacao", ['reason' => 'O equipamento já vinha riscado.'])
            ->assertNotFound();
        $this->actingAs($this->client)->postJson("/api/v1/acertos/{$this->reservation->id}/pagamento", ['payment_method' => 'reference'])
            ->assertNotFound();
        $this->actingAs($this->client)->postJson('/api/v1/acertos/999999/pagamento', ['payment_method' => 'reference'])
            ->assertNotFound();
    }

    // ---------- Admin ----------

    public function test_admin_lists_settlements_with_the_client_name(): void
    {
        $this->getJson('/api/v1/admin/acertos')->assertUnauthorized();
        $this->settlement(['status' => 'disputed', 'dispute_reason' => 'Não concordo.']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->getJson('/api/v1/admin/acertos')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'disputed')
            ->assertJsonPath('data.0.client_name', $this->client->name);

        $this->actingAs($admin)->getJson('/api/v1/admin/acertos?status=settled')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin)->getJson('/api/v1/admin/acertos?status=x')->assertUnprocessable();
        $this->actingAs($this->client)->getJson('/api/v1/admin/acertos')->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->getJson('/api/v1/admin/acertos')->assertForbidden();
    }

    public function test_admin_approves_a_review_lowering_the_damage_and_the_client_gets_the_deadline(): void
    {
        $this->settlement(['status' => 'review', 'damage_fee' => 90, 'proposed_damage_fee' => 90, 'contest_deadline' => null]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->postJson("/api/v1/admin/acertos/{$this->reservation->id}/decisao", ['late_fee' => 30, 'damage_fee' => 120])
            ->assertUnprocessable()->assertJsonValidationErrors('damage_fee');

        $this->actingAs($admin)->postJson("/api/v1/admin/acertos/{$this->reservation->id}/decisao", ['late_fee' => 30, 'damage_fee' => 60, 'note' => 'Reparação mais barata.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'proposed')
            ->assertJsonPath('data.damage_fee', 60)
            ->assertJsonPath('data.proposed_damage_fee', 90)
            ->assertJsonPath('data.can_contest', true);

        $this->assertDatabaseHas('notifications', ['users_id' => $this->client->id, 'title' => 'Acerto da caução da reserva '.ReservaService::reference($this->reservation->id)]);
    }

    public function test_admin_decides_a_dispute_and_the_deposit_is_settled_at_once(): void
    {
        $this->settlement(['status' => 'disputed', 'dispute_reason' => 'Não concordo.']);
        $admin = User::factory()->admin()->create();
        $this->mock(PaymentGateway::class, fn (MockInterface $m) => $m->shouldReceive('captureDeposit')->once()->with('credit_card', 'pi_hold', 30.0));

        $this->actingAs($admin)->postJson("/api/v1/admin/acertos/{$this->reservation->id}/decisao", ['late_fee' => 30, 'damage_fee' => 0, 'note' => 'O risco já existia.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'settled')
            ->assertJsonPath('data.charged', 30)
            ->assertJsonPath('data.returned', 70)
            ->assertJsonPath('data.decision_note', 'O risco já existia.');

        $this->actingAs($admin)->postJson("/api/v1/admin/acertos/{$this->reservation->id}/decisao", ['late_fee' => 0, 'damage_fee' => 0])
            ->assertStatus(409);
        $this->actingAs($admin)->postJson('/api/v1/admin/acertos/999999/decisao', ['late_fee' => 0, 'damage_fee' => 0])->assertNotFound();
        $this->actingAs($this->client)->postJson("/api/v1/admin/acertos/{$this->reservation->id}/decisao", ['late_fee' => 0, 'damage_fee' => 0])->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->postJson("/api/v1/admin/acertos/{$this->reservation->id}/decisao", ['late_fee' => 0, 'damage_fee' => 0])->assertForbidden();
    }

    public function test_admin_decision_requires_login(): void
    {
        $this->settlement(['status' => 'disputed']);

        $this->postJson("/api/v1/admin/acertos/{$this->reservation->id}/decisao", ['late_fee' => 0, 'damage_fee' => 0])->assertUnauthorized();
        $this->assertDatabaseHas('deposit_settlements', ['reservations_id' => $this->reservation->id, 'status' => 'disputed']);
    }
}
