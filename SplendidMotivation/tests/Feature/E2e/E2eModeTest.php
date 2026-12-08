<?php

namespace Tests\Feature\E2e;

use App\Contracts\LlmClient;
use App\Contracts\PaymentGateway;
use App\Integrations\E2e\E2eLlmClient;
use App\Integrations\E2e\E2ePaymentGateway;
use Tests\TestCase;

/**
 * O modo E2E (login de teste e fakes) nunca pode estar ligado por engano: só com E2E_MODE=true,
 * APP_ENV local/testing e fora do Kubernetes (config/e2e.php), e a rota de login nem existe fora dele.
 */
class E2eModeTest extends TestCase
{
    /** @param  array<string, string>  $vars */
    private function configWith(array $vars): bool
    {
        $backup = [];
        foreach ($vars as $key => $value) {
            $backup[$key] = getenv($key);
            putenv("{$key}={$value}");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }

        try {
            return (require base_path('config/e2e.php'))['enabled'];
        } finally {
            foreach ($backup as $key => $value) {
                if ($value === false) {
                    putenv($key);
                    unset($_ENV[$key], $_SERVER[$key]);
                } else {
                    putenv("{$key}={$value}");
                    $_ENV[$key] = $_SERVER[$key] = $value;
                }
            }
        }
    }

    public function test_only_local_or_testing_with_the_flag(): void
    {
        $this->assertFalse($this->configWith(['APP_ENV' => 'production', 'E2E_MODE' => 'true']));
        $this->assertFalse($this->configWith(['APP_ENV' => 'local', 'E2E_MODE' => 'false']));
        $this->assertTrue($this->configWith(['APP_ENV' => 'local', 'E2E_MODE' => 'true']));
        $this->assertTrue($this->configWith(['APP_ENV' => 'testing', 'E2E_MODE' => 'true']));
    }

    public function test_never_inside_a_kubernetes_pod_even_with_a_dev_env_in_the_secret(): void
    {
        $this->assertFalse($this->configWith(['APP_ENV' => 'local', 'E2E_MODE' => 'true', 'KUBERNETES_SERVICE_HOST' => '10.43.0.1']));
    }

    public function test_by_default_there_is_no_test_login_and_the_real_integrations_are_used(): void
    {
        $this->assertFalse(config('e2e.enabled'));
        $this->get('/_e2e/login/admin')->assertNotFound();
        $this->assertNotInstanceOf(E2ePaymentGateway::class, app(PaymentGateway::class));
        $this->assertNotInstanceOf(E2eLlmClient::class, app(LlmClient::class));
    }
}
