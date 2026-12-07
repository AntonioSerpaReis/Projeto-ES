<?php

namespace Tests\Feature\Pagamentos;

use App\Contracts\SavedCards;
use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Models\DepositSettlement;
use App\Models\Payment;
use App\Models\PaymentCustomer;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Pagamentos\SavedCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * GET /api/v1/pagamentos/cartoes e DELETE /api/v1/pagamentos/cartoes/{id} (pagamentosopenapi_1.yaml).
 */
class CartoesApiTest extends TestCase
{
    use RefreshDatabase;

    private const CARD_FIELDS = ['id', 'brand', 'last4', 'exp_month', 'exp_year', 'in_use'];

    private function clientWithCustomer(): User
    {
        $user = User::factory()->create();
        PaymentCustomer::query()->create(['user_id' => $user->id, 'provider' => 'stripe', 'customer_id' => 'cus_1']);

        return $user;
    }

    /** @return list<SavedCard> */
    private static function cards(): array
    {
        return [
            new SavedCard('pm_visa', 'visa', '4242', 12, 2028),
            new SavedCard('pm_master', 'mastercard', '4444', 3, 2027),
        ];
    }

    /** Pagamento por cartão numa reserva com o estado dado. */
    private function paidWith(User $user, string $paymentMethodId, string $status): void
    {
        $reservation = Reservation::factory()->create(['user_id' => $user->id, 'status' => $status]);
        Payment::factory()->create([
            'reservations_id' => $reservation->id, 'type' => 'deposit', 'amount' => 100, 'status' => 'completed',
            'payment_method' => 'credit_card', 'gateway_customer_id' => 'cus_1', 'gateway_payment_method_id' => $paymentMethodId,
        ]);
    }

    // ---------- GET /pagamentos/cartoes ----------

    public function test_lists_the_cards_and_marks_the_ones_in_use(): void
    {
        $user = $this->clientWithCustomer();
        $this->paidWith($user, 'pm_visa', 'confirmed');
        $this->paidWith($user, 'pm_master', 'completed');
        $this->mock(SavedCards::class, fn (MockInterface $m) => $m->shouldReceive('list')->once()->with('cus_1')->andReturn(self::cards()));

        $this->actingAs($user)->getJson('/api/v1/pagamentos/cartoes')
            ->assertOk()
            ->assertJsonStructure(['data' => [self::CARD_FIELDS]])
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0', ['id' => 'pm_visa', 'brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2028, 'in_use' => true])
            ->assertJsonPath('data.1.in_use', false);
    }

    public function test_client_without_stripe_customer_has_no_cards(): void
    {
        $this->mock(SavedCards::class, fn (MockInterface $m) => $m->shouldNotReceive('list'));

        $this->actingAs(User::factory()->create())->getJson('/api/v1/pagamentos/cartoes')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_list_returns_503_when_stripe_is_down(): void
    {
        $this->mock(SavedCards::class, fn (MockInterface $m) => $m->shouldReceive('list')->andThrow(new PaymentGatewayException('down')));

        $this->actingAs($this->clientWithCustomer())->getJson('/api/v1/pagamentos/cartoes')
            ->assertStatus(503)
            ->assertJsonStructure(['message']);
    }

    public function test_list_requires_authentication(): void
    {
        $this->getJson('/api/v1/pagamentos/cartoes')->assertUnauthorized();
    }

    public function test_staff_and_admin_cannot_list_cards(): void
    {
        $this->actingAs(User::factory()->staff()->create())->getJson('/api/v1/pagamentos/cartoes')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/v1/pagamentos/cartoes')->assertForbidden();
    }

    // ---------- DELETE /pagamentos/cartoes/{id} ----------

    public function test_removes_a_card_that_is_not_in_use(): void
    {
        $user = $this->clientWithCustomer();
        $this->paidWith($user, 'pm_master', 'completed');
        $this->paidWith($user, 'pm_master', 'cancelled');
        $this->mock(SavedCards::class, function (MockInterface $m) {
            $m->shouldReceive('list')->with('cus_1')->andReturn(self::cards());
            $m->shouldReceive('detach')->once()->with('pm_master');
        });

        $this->actingAs($user)->deleteJson('/api/v1/pagamentos/cartoes/pm_master')->assertNoContent();
    }

    public function test_card_in_use_by_an_open_reservation_cannot_be_removed(): void
    {
        foreach (['pending', 'confirmed', 'in_progress'] as $status) {
            $user = $this->clientWithCustomer();
            $this->paidWith($user, 'pm_visa', $status);
            $this->mock(SavedCards::class, function (MockInterface $m) {
                $m->shouldReceive('list')->andReturn(self::cards());
                $m->shouldNotReceive('detach');
            });

            $this->actingAs($user)->deleteJson('/api/v1/pagamentos/cartoes/pm_visa')
                ->assertStatus(409)
                ->assertJsonPath('message', 'Este cartão garante a caução de uma reserva em curso. Poderá removê-lo depois da devolução.');

            Payment::query()->delete();
        }
    }

    public function test_card_stays_in_use_until_the_settlement_is_closed(): void
    {
        $user = $this->clientWithCustomer();
        $this->paidWith($user, 'pm_visa', 'completed');
        DepositSettlement::query()->create([
            'reservations_id' => Payment::query()->value('reservations_id'), 'user_id' => $user->id, 'status' => 'proposed',
            'payment_method' => 'credit_card', 'deposit' => 100, 'late_fee' => 20, 'contest_deadline' => now()->addDay(),
        ]);
        $this->mock(SavedCards::class, function (MockInterface $m) {
            $m->shouldReceive('list')->andReturn(self::cards());
            $m->shouldNotReceive('detach');
        });

        $this->actingAs($user)->getJson('/api/v1/pagamentos/cartoes')->assertJsonPath('data.0.in_use', true);
        $this->actingAs($user)->deleteJson('/api/v1/pagamentos/cartoes/pm_visa')->assertStatus(409);
    }

    public function test_card_of_another_client_returns_404(): void
    {
        $this->mock(SavedCards::class, function (MockInterface $m) {
            $m->shouldReceive('list')->andReturn(self::cards());
            $m->shouldNotReceive('detach');
        });

        $this->actingAs($this->clientWithCustomer())->deleteJson('/api/v1/pagamentos/cartoes/pm_someone_else')->assertNotFound();
        $this->actingAs(User::factory()->create())->deleteJson('/api/v1/pagamentos/cartoes/pm_visa')->assertNotFound();
    }

    public function test_remove_returns_503_when_stripe_is_down(): void
    {
        $this->mock(SavedCards::class, function (MockInterface $m) {
            $m->shouldReceive('list')->andReturn(self::cards());
            $m->shouldReceive('detach')->andThrow(new PaymentGatewayException('down'));
        });

        $this->actingAs($this->clientWithCustomer())->deleteJson('/api/v1/pagamentos/cartoes/pm_master')->assertStatus(503);
    }

    public function test_remove_requires_a_client(): void
    {
        $this->deleteJson('/api/v1/pagamentos/cartoes/pm_visa')->assertUnauthorized();
        $this->actingAs(User::factory()->staff()->create())->deleteJson('/api/v1/pagamentos/cartoes/pm_visa')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->deleteJson('/api/v1/pagamentos/cartoes/pm_visa')->assertForbidden();
    }
}
