<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

/** Registo estruturado de cada pedido (LogHttpRequests): sem dados pessoais e sem as verificações de saúde. */
class LogHttpRequestsTest extends TestCase
{
    use RefreshDatabase;

    private TestHandler $logs;

    protected function setUp(): void
    {
        parent::setUp();

        config(['logging.channels.structured_json' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        Log::forgetChannel('structured_json');
        $this->logs = Log::channel('structured_json')->getLogger()->getHandlers()[0];
    }

    public function test_logs_the_user_id_and_never_the_email(): void
    {
        $user = User::factory()->create(['email' => 'cliente@exemplo.pt']);

        $this->actingAs($user)->get('/catalogo')->assertOk();

        $record = collect($this->logs->getRecords())->first(fn ($r) => $r->message === 'GET /catalogo 200');
        $this->assertNotNull($record);
        $this->assertSame((string) $user->id, $record->context['user']);
        $this->assertStringNotContainsString('cliente@exemplo.pt', json_encode($this->logs->getRecords()));
    }

    public function test_anonymous_requests_and_health_checks(): void
    {
        $this->get('/catalogo')->assertOk();
        $this->get('/up')->assertOk();

        $messages = collect($this->logs->getRecords())->pluck('message');
        $this->assertContains('GET /catalogo 200', $messages);
        $this->assertNotContains('GET /up 200', $messages);
        $this->assertSame('anonymous', collect($this->logs->getRecords())->firstWhere('message', 'GET /catalogo 200')->context['user']);
    }
}
