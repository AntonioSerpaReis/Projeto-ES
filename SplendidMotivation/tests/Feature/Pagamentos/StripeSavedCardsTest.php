<?php

namespace Tests\Feature\Pagamentos;

use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Integrations\Stripe\StripeSavedCards;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * Cartões guardados no Stripe, sem rede: o cliente HTTP é falso e verifica-se o que é pedido.
 */
class StripeSavedCardsTest extends TestCase
{
    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    /** @param  callable(string, string): array{0: array, 1: int}  $respond */
    private function fakeStripe(callable $respond, array &$requests): StripeSavedCards
    {
        ApiRequestor::setHttpClient(new class($respond, $requests) implements ClientInterface
        {
            public function __construct(private $respond, private array &$requests) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $path = parse_url($absUrl, PHP_URL_PATH);
                $this->requests[] = ['method' => $method, 'path' => $path, 'params' => $params];
                [$body, $code] = ($this->respond)($method, $path);

                return [json_encode($body), $code, []];
            }
        });

        return new StripeSavedCards('sk_test_123', new StripeClient('sk_test_123'));
    }

    public function test_lists_the_customer_cards(): void
    {
        $requests = [];
        $cards = $this->fakeStripe(fn () => [[
            'object' => 'list',
            'data' => [
                ['id' => 'pm_1', 'object' => 'payment_method', 'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2028]],
                ['id' => 'pm_2', 'object' => 'payment_method', 'card' => ['brand' => 'mastercard', 'last4' => '4444', 'exp_month' => 3, 'exp_year' => 2027]],
            ],
        ], 200], $requests)->list('cus_1');

        $this->assertSame('/v1/customers/cus_1/payment_methods', $requests[0]['path']);
        $this->assertSame('card', $requests[0]['params']['type']);
        $this->assertCount(2, $cards);
        $this->assertSame(['pm_1', 'visa', '4242', 12, 2028], [$cards[0]->id, $cards[0]->brand, $cards[0]->last4, $cards[0]->expMonth, $cards[0]->expYear]);
    }

    public function test_detaches_a_card(): void
    {
        $requests = [];
        $this->fakeStripe(fn () => [['id' => 'pm_1', 'object' => 'payment_method', 'customer' => null], 200], $requests)->detach('pm_1');

        $this->assertSame(['post', '/v1/payment_methods/pm_1/detach'], [$requests[0]['method'], $requests[0]['path']]);
    }

    public function test_stripe_errors_become_gateway_exceptions(): void
    {
        $requests = [];
        $cards = $this->fakeStripe(fn () => [['error' => ['message' => 'boom']], 500], $requests);

        $this->expectException(PaymentGatewayException::class);
        $cards->list('cus_1');
    }

    public function test_without_secret_is_not_configured(): void
    {
        try {
            (new StripeSavedCards(null))->list('cus_1');
            $this->fail('Devia lançar PaymentGatewayException.');
        } catch (PaymentGatewayException $e) {
            $this->assertSame(PaymentGatewayException::NOT_CONFIGURED, $e->reason);
        }
    }
}
