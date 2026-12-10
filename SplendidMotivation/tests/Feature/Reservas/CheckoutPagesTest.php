<?php

namespace Tests\Feature\Reservas;

use App\Models\Bill;
use App\Models\CartItem;
use App\Models\Equipment;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Páginas Carrinho (5), Checkout (12/12b), Pagamento (13), Pedido confirmado (14) e Fatura (15)
 * com dados reais: os totais vêm sempre do servidor.
 */
class CheckoutPagesTest extends TestCase
{
    use RefreshDatabase;

    private function day(int $offset): string
    {
        return now()->addDays($offset)->toDateString();
    }

    /** 2 × €120/dia durante 3 dias, caução €150/un. → subtotal 720, IVA 165,60, caução 300. */
    private function userWithCart(): array
    {
        $user = User::factory()->create();
        $equipment = Equipment::factory()->create([
            'name' => 'Coluna Line Array 2000W', 'slug' => 'coluna-line-array-2000w',
            'daily_rate' => 120, 'security_deposit' => 150, 'stock_total' => 6,
        ]);
        $item = CartItem::factory()->create([
            'user_id' => $user->id, 'equipment_id' => $equipment->id, 'quantity' => 2,
            'start_date' => $this->day(10), 'end_date' => $this->day(13),
        ]);

        return [$user, $equipment, $item];
    }

    /** Reserva de 1 × €100/dia durante 3 dias (300 + IVA 69 + caução 50 = 419). */
    private function reservation(User $user, string $status = 'pending'): Reservation
    {
        $equipment = Equipment::factory()->create(['name' => 'Mesa de Mistura Digital', 'daily_rate' => 100, 'security_deposit' => 50]);
        $reservation = Reservation::factory()->create([
            'user_id' => $user->id, 'status' => $status, 'delivery_method' => 'pickup', 'delivery_address' => null,
            'total_amount' => 419, 'expires_at' => $status === 'pending' ? now()->addMinutes(15) : null,
        ]);
        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id, 'equipment_id' => $equipment->id, 'quantity' => 1,
            'price_per_day' => 100, 'start_date' => $this->day(10), 'end_date' => $this->day(13),
        ]);

        return $reservation;
    }

    public function test_cart_shows_server_totals_and_equipment_link(): void
    {
        [$user, , $item] = $this->userWithCart();

        $this->actingAs($user)->get('/carrinho')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Cliente/Carrinho')
                ->where('cart.items.0.id', $item->id)
                ->where('cart.items.0.slug', 'coluna-line-array-2000w')
                ->where('cart.items.0.days', 3)
                ->where('cart.items.0.subtotal', 720) // €120 × 3 dias × 2 un.
                ->where('cart.totals.subtotal', 720)
                ->where('cart.totals.deposit', 300)
                ->where('cart.totals.vat', 165.6)
                ->where('cart.totals.total', 1185.6)
                ->where('unavailable', [])
                ->where('cart_count', 1)); // badge da navbar
    }

    public function test_cart_flags_lines_without_stock(): void
    {
        [$user, $equipment] = $this->userWithCart();
        $equipment->update(['stock_total' => 1]);

        $this->actingAs($user)->get('/carrinho')
            ->assertInertia(fn (Assert $page) => $page->has('unavailable', 1));
    }

    public function test_checkout_shows_totals_for_pickup_and_delivery(): void
    {
        [$user] = $this->userWithCart();
        config(['pagamentos.checkout.delivery_fee' => 30]);

        $this->actingAs($user)->get('/checkout')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Cliente/Checkout')
                ->has('cart.items', 1)
                ->where('totals_by_method.pickup.total', 1185.6)
                ->where('totals_by_method.delivery.delivery_fee', 30)
                ->where('totals_by_method.delivery.vat', 172.5) // (720 + 30) × 23%
                ->where('totals_by_method.delivery.total', 1222.5)
                ->where('contact.email', $user->email)
                ->where('delivery_fee', 30)
                ->where('pickup_days_before', 2));
    }

    public function test_checkout_and_payment_redirect_to_cart_when_cart_is_empty(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/checkout')->assertRedirect(route('carrinho'));
        $this->actingAs($user)->get('/checkout/pagamento')->assertRedirect(route('carrinho'));
    }

    public function test_payment_page_uses_the_chosen_delivery_method(): void
    {
        [$user] = $this->userWithCart();
        config(['pagamentos.stripe.key' => 'pk_test_123']);

        $this->actingAs($user)->get('/checkout/pagamento?entrega=delivery')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Cliente/Pagamento')
                ->where('delivery_method', 'delivery')
                ->where('cart.totals.delivery_fee', 30)
                ->where('reservation_id', null)
                ->where('stripe_key', 'pk_test_123'));
    }

    public function test_payment_page_for_an_existing_pending_reservation(): void
    {
        $user = User::factory()->create();
        $reservation = $this->reservation($user);

        $this->actingAs($user)->get("/checkout/pagamento?reserva={$reservation->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('reservation_id', $reservation->id)
                ->where('cart.items.0.name', 'Mesa de Mistura Digital')
                ->where('cart.items.0.subtotal', 300)
                ->where('cart.totals.total', 419));
    }

    public function test_payment_page_rules_for_reservations(): void
    {
        $user = User::factory()->create();
        $paid = $this->reservation($user, 'confirmed');
        $other = $this->reservation(User::factory()->create());

        $this->actingAs($user)->get("/checkout/pagamento?reserva={$paid->id}")
            ->assertRedirect(route('checkout.confirmado', ['reserva' => $paid->id]));
        $this->actingAs($user)->get("/checkout/pagamento?reserva={$other->id}")->assertForbidden();
        $this->actingAs($user)->get('/checkout/pagamento?reserva=9999')->assertNotFound();
    }

    public function test_confirmation_shows_the_receipt(): void
    {
        $user = User::factory()->create();
        $reservation = $this->reservation($user, 'confirmed');
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'payment', 'status' => 'completed', 'payment_method' => 'credit_card', 'amount' => 369]);
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'deposit', 'status' => 'completed', 'payment_method' => 'credit_card', 'amount' => 50]);

        $this->actingAs($user)->get("/checkout/confirmado?reserva={$reservation->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Cliente/PedidoConfirmado')
                ->where('order.id', $reservation->id)
                ->where('order.status', 'confirmed')
                ->where('order.payment_method', 'Cartão')
                ->where('order.deposit', 50)
                ->where('order.total_paid', 419)
                ->where('order.start_date', $this->day(10))
                ->where('order.deposit_label', 'Caução cativada no cartão')
                ->where('order.awaiting_payment', false)
                ->missing('email'));
    }

    public function test_confirmation_while_mbway_is_pending_polls_and_labels_the_deposit(): void
    {
        $user = User::factory()->create();
        $reservation = $this->reservation($user);
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'payment', 'status' => 'pending', 'payment_method' => 'mbway', 'amount' => 369]);
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'deposit', 'status' => 'pending', 'payment_method' => 'mbway', 'amount' => 50]);

        $this->actingAs($user)->get("/checkout/confirmado?reserva={$reservation->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Cliente/PedidoConfirmado')
                ->where('order.status', 'pending')
                ->where('order.awaiting_payment', true)
                ->where('order.deposit', 50)
                ->where('order.deposit_label', 'Caução')
                ->where('order.status_message', 'Aceite o pagamento na app MB WAY para confirmar a reserva.'));
    }

    public function test_confirmation_labels_a_deposit_paid_by_mbway_and_a_deferred_card_hold(): void
    {
        $user = User::factory()->create();
        $mbway = $this->reservation($user, 'confirmed');
        Payment::factory()->create(['reservations_id' => $mbway->id, 'type' => 'payment', 'status' => 'completed', 'payment_method' => 'mbway', 'amount' => 369]);
        Payment::factory()->create(['reservations_id' => $mbway->id, 'type' => 'deposit', 'status' => 'completed', 'payment_method' => 'mbway', 'amount' => 50]);

        $card = $this->reservation($user, 'confirmed');
        Payment::factory()->create(['reservations_id' => $card->id, 'type' => 'payment', 'status' => 'completed', 'payment_method' => 'credit_card', 'amount' => 369]);
        Payment::factory()->create(['reservations_id' => $card->id, 'type' => 'deposit', 'status' => 'pending', 'payment_method' => 'credit_card', 'amount' => 50, 'authorize_on' => '2027-01-08']);

        $this->actingAs($user)->get("/checkout/confirmado?reserva={$mbway->id}")
            ->assertInertia(fn (Assert $page) => $page->where('order.deposit_label', 'Caução paga (devolvida no fim)')->where('order.deposit', 50));
        $this->actingAs($user)->get("/checkout/confirmado?reserva={$card->id}")
            ->assertInertia(fn (Assert $page) => $page->where('order.deposit_label', 'Caução a cativar a 08/01/2027')->where('order.deposit', 50));
    }

    public function test_confirmation_rules(): void
    {
        $user = User::factory()->create();
        $other = $this->reservation(User::factory()->create(), 'confirmed');

        $this->actingAs($user)->get('/checkout/confirmado')->assertRedirect(route('reservas'));
        $this->actingAs($user)->get("/checkout/confirmado?reserva={$other->id}")->assertForbidden();
        $this->actingAs($user)->get('/checkout/confirmado?reserva=9999')->assertNotFound();
    }

    public function test_invoice_page_shows_the_bill(): void
    {
        $user = User::factory()->create(['name' => 'João Silva', 'billing_name' => null, 'nif' => '123456789', 'address' => 'Rua Exemplo 12', 'postal_code' => '9500-000', 'city' => 'Ponta Delgada']);
        $reservation = $this->reservation($user, 'confirmed');
        Payment::factory()->create(['reservations_id' => $reservation->id, 'type' => 'payment', 'status' => 'completed', 'payment_method' => 'mbway', 'amount' => 369]);
        Bill::factory()->create([
            'reservations_id' => $reservation->id, 'invoice_number' => 'FT 2026/000001', 'status' => 'paid',
            'subtotal' => 300, 'tax_rate' => 23, 'tax_amount' => 69, 'total_amount' => 369,
        ]);

        $this->actingAs($user)->get("/reservas/{$reservation->id}/fatura")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Cliente/Fatura')
                ->where('order.invoice_number', 'FT 2026/000001')
                ->where('order.payment_method', 'MB WAY')
                ->where('order.customer.name', 'João Silva')
                ->where('order.customer.address', 'Rua Exemplo 12, 9500-000 Ponta Delgada')
                ->where('order.items.0.days', 3)
                ->where('order.totals.subtotal', 300)
                ->where('order.totals.delivery_fee', 0)
                ->where('order.totals.vat', 69)
                ->where('order.totals.deposit', 50)
                ->where('order.totals.total', 419));
    }

    public function test_invoice_rules(): void
    {
        $user = User::factory()->create();
        $unpaid = $this->reservation($user);
        $other = $this->reservation(User::factory()->create(), 'confirmed');
        Bill::factory()->create(['reservations_id' => $other->id]);

        $this->actingAs($user)->get("/reservas/{$unpaid->id}/fatura")->assertNotFound();
        $this->actingAs($user)->get("/reservas/{$other->id}/fatura")->assertForbidden();
        $this->actingAs($user)->get('/reservas/9999/fatura')->assertNotFound();
    }
}
