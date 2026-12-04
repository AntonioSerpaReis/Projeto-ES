<?php

namespace App\Providers;

use App\Contracts\Auth0Management;
use App\Contracts\LlmClient;
use App\Contracts\PaymentGateway;
use App\Integrations\Auth0Management\Auth0ManagementClient;
use App\Integrations\Eupago\EupagoPaymentGateway;
use App\Integrations\Llm\GeminiLlmClient;
use App\Integrations\Payments\PaymentGatewayRouter;
use App\Integrations\Stripe\StripePaymentGateway;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Laravel\Cashier\Cashier;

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

        // Assistente de orçamento: LLM só no servidor (config/llm.php).
        $this->app->bind(LlmClient::class, fn () => new GeminiLlmClient(
            config('llm.gemini.api_key'),
            (string) config('llm.model'),
            config('llm.fallback_model') ?: null,
            (string) config('llm.gemini.base_url'),
            (int) config('llm.timeout'),
            (string) config('llm.thinking_level'),
        ));

        // Os webhooks do Stripe entram só por /api/v1/pagamentos/webhooks/stripe, com a assinatura sempre
        // verificada. A rota /stripe/webhook do Cashier aceita pedidos sem assinatura quando falta o segredo.
        Cashier::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);
    }
}
