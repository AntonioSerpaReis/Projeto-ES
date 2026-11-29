<?php

namespace Tests;

use Auth0\Laravel\Entities\CredentialEntity;
use Auth0\Laravel\Guards\GuardContract;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Os testes PHP não dependem do servidor do Vite nem de um build (public/build).
        $this->withoutVite();
    }

    /**
     * actingAs() com os guards do Auth0: o SDK só aceita o utilizador simulado
     * através de "impersonation" (sem falar com o Auth0). Funciona para o guard
     * web (sessão) e api (Bearer): actingAs($user) ou actingAs($user, 'api').
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $instance = $this->app['auth']->guard($guard);

        if ($instance instanceof GuardContract) {
            $instance->setImpersonating(CredentialEntity::create(user: $user));
        }

        return parent::actingAs($user, $guard);
    }
}
