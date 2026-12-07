<?php

namespace Tests\Unit\Pagamentos;

use App\Support\Reservas\OrderPresenter;
use Tests\TestCase;

class PaymentMethodLabelTest extends TestCase
{
    public function test_card_with_brand_and_last4(): void
    {
        $this->assertSame('Visa •••• 4242', OrderPresenter::paymentMethodLabel('credit_card', 'visa', '4242'));
        $this->assertSame('American Express •••• 0005', OrderPresenter::paymentMethodLabel('credit_card', 'amex', '0005'));
        $this->assertSame('Cartão •••• 1881', OrderPresenter::paymentMethodLabel('credit_card', 'desconhecida', '1881'));
    }

    public function test_without_card_details(): void
    {
        $this->assertSame('Cartão', OrderPresenter::paymentMethodLabel('credit_card'));
        $this->assertSame('MB WAY', OrderPresenter::paymentMethodLabel('mbway', 'visa', '4242'));
        $this->assertSame('Multibanco', OrderPresenter::paymentMethodLabel('reference'));
        $this->assertSame('—', OrderPresenter::paymentMethodLabel(null));
    }
}
