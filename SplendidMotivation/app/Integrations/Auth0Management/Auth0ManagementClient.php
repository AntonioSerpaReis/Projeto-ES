<?php

namespace App\Integrations\Auth0Management;

use App\Contracts\Auth0Management;
use App\Exceptions\Auth0ManagementException;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP para o Auth0 (Authentication API e, mais à frente, Management API).
 */
class Auth0ManagementClient implements Auth0Management
{
    public function __construct(
        private readonly string $domain,
        private readonly string $clientId,
        private readonly string $databaseConnection,
    ) {}

    public function sendPasswordChangeEmail(User $user): void
    {
        try {
            $response = Http::timeout(10)->asJson()->post("https://{$this->domain}/dbconnections/change_password", [
                'client_id' => $this->clientId,
                'email' => $user->email,
                'connection' => $this->databaseConnection,
            ]);
        } catch (ConnectionException $e) {
            throw new Auth0ManagementException('Auth0 indisponível: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new Auth0ManagementException("Auth0 recusou change_password ({$response->status()}): {$response->body()}");
        }
    }
}
