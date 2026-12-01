<?php

namespace Tests\Feature\Pagamentos;

use App\Exceptions\Pagamentos\PaymentGatewayException;
use App\Integrations\Eupago\EupagoPaymentGateway;
use App\Integrations\Stripe\StripePaymentGateway;
use App\Support\Pagamentos\PaymentCharge;
use App\Support\Pagamentos\PaymentResult;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * Integrações Eupago e Stripe sem rede: os pedidos HTTP são falsos e verifica-se o que é enviado.
 */
class PaymentGatewaysTest extends TestCase
{
    private function charge(string $method, array $overrides = []): PaymentCharge
    {
        return new PaymentCharge(...array_merge([
            'method' => $method,
            'reservationId' => 418,
            'description' => 'Reserva #0418',
            'amount' => 738.0,
            'deposit' => 100.0,
            'idempotencyKey' => 'pagamento-1',
            'customerEmail' => 'joao@exemplo.pt',
            'customerId' => 5,
            'cardToken' => 'pm_card_visa',
            'mbwayPhone' => '+351912345678',
            'referenceExpiresOn' => now()->addDays(2),
        ], $overrides));
    }

    private function eupago(?string $apiKey = 'demo-key'): EupagoPaymentGateway
    {
        return new EupagoPaymentGateway('https://sandbox.eupago.pt', $apiKey, 'secret');
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    // ---------- Eupago ----------

    public function test_eupago_mbway_request(): void
    {
        Http::fake(['sandbox.eupago.pt/api/v1.02/mbway/create' => Http::response([
            'transactionStatus' => 'Success', 'transactionID' => 'TX-1', 'reference' => '999',
        ], 201)]);

        $result = $this->eupago()->charge($this->charge('mbway'));

        $this->assertSame(PaymentResult::PENDING, $result->status);
        $this->assertSame('TX-1', $result->paymentReference);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'ApiKey demo-key')
            && $request['payment']['identifier'] === 'RES-418'
            && $request['payment']['amount'] == ['value' => 838, 'currency' => 'EUR'] // aluguer + caução
            && $request['payment']['customerPhone'] === '912345678'
            && $request['payment']['countryCode'] === '351');
    }

    public function test_eupago_mbway_refused(): void
    {
        Http::fake(['*' => Http::response(['transactionStatus' => 'Rejected', 'text' => 'Invalid phone'], 200)]);

        $this->assertSame(PaymentResult::FAILED, $this->eupago()->charge($this->charge('mbway'))->status);
    }

    public function test_eupago_multibanco_reference(): void
    {
        Http::fake(['sandbox.eupago.pt/clientes/rest_api/multibanco/create' => Http::response([
            'sucesso' => true, 'estado' => 0, 'entidade' => '12345', 'referencia' => '123456789', 'valor' => 838,
        ])]);

        $result = $this->eupago()->charge($this->charge('reference'));

        $this->assertSame(PaymentResult::PENDING, $result->status);
        $this->assertSame(['entity' => '12345', 'reference' => '123 456 789', 'amount' => 838.0], $result->multibanco);
        Http::assertSent(fn (Request $request) => $request['chave'] === 'demo-key'
            && $request['valor'] == 838
            && $request['id'] === 'RES-418'
            && $request['per_dup'] === 0
            && $request['data_fim'] === now()->addDays(2)->format('Y-m-d'));
    }

    public function test_eupago_down_or_not_configured_throws(): void
    {
        Http::fake(['*' => Http::response('erro', 502)]);

        try {
            $this->eupago()->charge($this->charge('reference'));
            $this->fail('Devia ter lançado PaymentGatewayException.');
        } catch (PaymentGatewayException $e) {
            $this->assertSame(PaymentGatewayException::UNAVAILABLE, $e->reason);
        }

        try {
            $this->eupago(apiKey: null)->charge($this->charge('mbway'));
            $this->fail('Devia ter lançado PaymentGatewayException.');
        } catch (PaymentGatewayException $e) {
            $this->assertSame(PaymentGatewayException::NOT_CONFIGURED, $e->reason);
        }
    }

    // ---------- Stripe ----------

    /**
     * Cliente HTTP falso do Stripe: regista os pedidos e responde conforme o caminho.
     *
     * @param  callable(string, array): array{0: array, 1: int}  $respond
     */
    private function fakeStripe(callable $respond, array &$requests): StripePaymentGateway
    {
        ApiRequestor::setHttpClient(new class($respond, $requests) implements ClientInterface
        {
            public function __construct(private $respond, private array &$requests) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $path = parse_url($absUrl, PHP_URL_PATH);
                $this->requests[] = ['path' => $path, 'params' => $params, 'headers' => $headers];
                [$body, $code] = ($this->respond)($path, $params);

                return [json_encode($body), $code, []];
            }
        });

        return new StripePaymentGateway('sk_test_123', 'whsec_x', 300, new StripeClient('sk_test_123'));
    }

    private static function stripeOk(string $path, array $params, string $paymentStatus = 'succeeded'): array
    {
        return match (true) {
            $path === '/v1/customers' => [['id' => 'cus_1', 'object' => 'customer'], 200],
            str_ends_with($path, '/attach') => [['id' => 'pm_card_visa', 'object' => 'payment_method'], 200],
            $path === '/v1/payment_methods' => [['id' => 'pm_from_tok', 'object' => 'payment_method'], 200],
            $path === '/v1/payment_intents' => [[
                'id' => $params['capture_method'] === 'manual' ? 'pi_deposit' : 'pi_payment',
                'object' => 'payment_intent',
                'status' => $params['capture_method'] === 'manual' ? 'requires_capture' : $paymentStatus,
                'amount' => $params['amount'],
            ], 200],
            str_ends_with($path, '/cancel') => [['id' => 'pi_deposit', 'object' => 'payment_intent', 'status' => 'canceled'], 200],
            default => [['error' => ['message' => "unexpected {$path}"]], 500],
        };
    }

    public function test_stripe_card_holds_deposit_then_charges_rental(): void
    {
        $requests = [];
        $gateway = $this->fakeStripe(fn ($path, $params) => self::stripeOk($path, $params), $requests);

        $result = $gateway->charge($this->charge('credit_card'));

        $this->assertSame(PaymentResult::COMPLETED, $result->status);
        $this->assertSame('pi_payment', $result->paymentReference);
        $this->assertSame('pi_deposit', $result->depositReference);

        $intents = array_values(array_filter($requests, fn ($r) => $r['path'] === '/v1/payment_intents'));
        $this->assertCount(2, $intents);
        // 1.º caução cativada (captura manual), 2.º aluguer cobrado.
        $this->assertSame(['manual', 10000], [$intents[0]['params']['capture_method'], $intents[0]['params']['amount']]);
        $this->assertSame(['automatic', 73800], [$intents[1]['params']['capture_method'], $intents[1]['params']['amount']]);
        $this->assertSame('eur', $intents[1]['params']['currency']);
        $this->assertSame('true', $intents[1]['params']['error_on_requires_action']); // o SDK envia booleanos como texto
        $this->assertSame('418', $intents[1]['params']['metadata']['reservation_id']);
        $this->assertContains('Idempotency-Key: pagamento-1-payment', $intents[1]['headers']);
    }

    public function test_stripe_declined_card_releases_deposit(): void
    {
        $requests = [];
        $gateway = $this->fakeStripe(function ($path, $params) {
            if ($path === '/v1/payment_intents' && $params['capture_method'] === 'automatic') {
                return [['error' => [
                    'type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'insufficient_funds',
                    'message' => 'Your card has insufficient funds.',
                ]], 402];
            }

            return self::stripeOk($path, $params);
        }, $requests);

        $result = $gateway->charge($this->charge('credit_card'));

        $this->assertSame(PaymentResult::FAILED, $result->status);
        $this->assertSame('O cartão não tem saldo suficiente.', $result->failureMessage);
        $this->assertContains('/v1/payment_intents/pi_deposit/cancel', array_column($requests, 'path'));
    }

    public function test_stripe_converts_legacy_tokens(): void
    {
        $requests = [];
        $gateway = $this->fakeStripe(fn ($path, $params) => self::stripeOk($path, $params), $requests);

        $gateway->charge($this->charge('credit_card', ['cardToken' => 'tok_visa', 'deposit' => 0.0]));

        $created = array_values(array_filter($requests, fn ($r) => $r['path'] === '/v1/payment_methods'));
        $this->assertSame('tok_visa', $created[0]['params']['card']['token']);
        // Sem caução: só um PaymentIntent.
        $this->assertCount(1, array_filter($requests, fn ($r) => $r['path'] === '/v1/payment_intents'));
    }

    public function test_stripe_without_secret_is_not_configured(): void
    {
        $this->expectException(PaymentGatewayException::class);

        (new StripePaymentGateway(null, null))->charge($this->charge('credit_card'));
    }
}
