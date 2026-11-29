<?php

namespace App\Providers;

use App\Contracts\Auth0Management;
use App\Integrations\Auth0Management\Auth0ManagementClient;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);
    }
}
