<?php

namespace App\Providers;

use App\Contracts\Auth0Management;
use App\Contracts\EventPublisher;
use App\Contracts\GeocodingProvider;
use App\Contracts\LlmClient;
use App\Contracts\PaymentGateway;
use App\Contracts\RouteProvider;
use App\Contracts\SavedCards;
use App\Contracts\SmsSender;
use App\Integrations\Auth0Management\Auth0ManagementClient;
use App\Integrations\Aws\SnsSmsSender;
use App\Integrations\E2e\E2eLlmClient;
use App\Integrations\E2e\E2ePaymentGateway;
use App\Integrations\Eupago\EupagoPaymentGateway;
use App\Integrations\Llm\GeminiLlmClient;
use App\Integrations\OpenRouteService\OpenRouteServiceClient;
use App\Integrations\OpenStreetMap\NominatimGeocoder;
use App\Integrations\Payments\PaymentGatewayRouter;
use App\Integrations\RabbitMq\RabbitMqConnector;
use App\Integrations\RabbitMq\RabbitMqEventPublisher;
use App\Integrations\Sms\LogSmsSender;
use App\Integrations\Stripe\StripePaymentGateway;
use App\Integrations\Stripe\StripeSavedCards;
use App\Support\Eventos\SyncEventPublisher;
use Aws\Sns\SnsClient;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Integrações externas atrás de interfaces (app/Contracts) para trocar de fornecedor e mockar nos testes.
        $this->app->bind(Auth0Management::class, fn () => new Auth0ManagementClient(
            domain: (string) config('services.auth0.domain'),
            clientId: (string) config('services.auth0.client_id'),
            databaseConnection: (string) config('services.auth0.db_connection'),
            managementClientId: config('services.auth0.management_client_id'),
            managementClientSecret: config('services.auth0.management_client_secret'),
        ));

        // Pagamentos: cartão → Stripe, MB WAY/Multibanco → Eupago (config/pagamentos.php, chaves no .env).
        $this->app->bind(StripePaymentGateway::class, fn () => new StripePaymentGateway(
            secret: config('pagamentos.stripe.secret'),
            webhookSecret: config('pagamentos.stripe.webhook_secret'),
            webhookTolerance: (int) config('pagamentos.stripe.webhook_tolerance'),
        ));
        $this->app->bind(EupagoPaymentGateway::class, fn () => new EupagoPaymentGateway(
            baseUrl: (string) config('pagamentos.eupago.base_url'),
            apiKey: config('pagamentos.eupago.api_key'),
            webhookSecret: config('pagamentos.eupago.webhook_secret'),
            timeout: (int) config('pagamentos.eupago.timeout'),
            clientId: config('pagamentos.eupago.client_id'),
            clientSecret: config('pagamentos.eupago.client_secret'),
        ));
        $this->app->bind(PaymentGateway::class, PaymentGatewayRouter::class);
        $this->app->bind(SavedCards::class, fn () => new StripeSavedCards(config('pagamentos.stripe.secret')));

        // Mapas e rotas de entrega (config/mapas.php): chaves só no servidor.
        $this->app->bind(GeocodingProvider::class, fn () => new NominatimGeocoder(
            (string) config('mapas.geocoding.base_url'),
            (string) config('mapas.geocoding.user_agent'),
            (string) config('mapas.geocoding.country_codes'),
            config('mapas.geocoding.viewbox') ?: null,
            (int) config('mapas.timeout'),
            (bool) config('mapas.geocoding.bounded'),
        ));
        $this->app->bind(RouteProvider::class, fn () => new OpenRouteServiceClient(
            config('mapas.openrouteservice.api_key'),
            (string) config('mapas.openrouteservice.base_url'),
            (string) config('mapas.openrouteservice.optimization_url'),
            (string) config('mapas.openrouteservice.profile'),
            (int) config('mapas.timeout'),
        ));

        // Assistente de orçamento: LLM só no servidor (config/llm.php).
        $this->app->bind(LlmClient::class, fn () => new GeminiLlmClient(
            config('llm.gemini.api_key'),
            (string) config('llm.model'),
            config('llm.fallback_model') ?: null,
            (string) config('llm.gemini.base_url'),
            (int) config('llm.timeout'),
            (string) config('llm.thinking_level'),
        ));

        // Eventos de domínio: RabbitMQ (exchange topic splendid.events) ou, sem broker, entrega síncrona.
        $this->app->bind(RabbitMqConnector::class, fn () => new RabbitMqConnector(config('rabbitmq')));
        $this->app->bind(EventPublisher::class, fn ($app) => config('rabbitmq.driver') === 'sync'
            ? $app->make(SyncEventPublisher::class)
            : $app->make(RabbitMqEventPublisher::class));

        // SMS (lembretes das reservas): Amazon SNS em produção, só log em local (config/services.php).
        $this->app->bind(SmsSender::class, fn () => config('services.sms.driver') === 'sns'
            ? new SnsSmsSender(
                new SnsClient(array_filter([
                    'version' => '2010-03-31',
                    'region' => (string) config('services.sms.region'),
                    'credentials' => config('services.sms.key') && config('services.sms.secret')
                        ? ['key' => config('services.sms.key'), 'secret' => config('services.sms.secret')]
                        : null,
                ])),
                config('services.sms.sender_id') ?: null,
            )
            : new LogSmsSender);

        // Testes E2E (config/e2e.php, só em local/testing): pagamentos e LLM falsos, sem rede nem chaves.
        if (config('e2e.enabled')) {
            $this->app->bind(PaymentGateway::class, E2ePaymentGateway::class);
            $this->app->bind(LlmClient::class, E2eLlmClient::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);
    }
}
