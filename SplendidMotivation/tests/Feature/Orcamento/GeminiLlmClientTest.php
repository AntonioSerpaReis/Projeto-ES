<?php

namespace Tests\Feature\Orcamento;

use App\Exceptions\Orcamento\LlmUnavailableException;
use App\Integrations\Llm\GeminiLlmClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Cliente do Gemini (API REST generateContent) com respostas falsas: nunca chama a Google.
 */
class GeminiLlmClientTest extends TestCase
{
    private const URL = 'https://gemini.test/v1beta/models/';

    private function client(?string $key = 'AQ.chave-de-teste', ?string $fallback = 'modelo-reserva'): GeminiLlmClient
    {
        return new GeminiLlmClient($key, 'modelo-principal', $fallback, 'https://gemini.test/v1beta', 5, 'minimal');
    }

    private function tools(): array
    {
        return [['name' => 'propor_pacote', 'description' => 'Propõe.', 'parameters' => ['type' => 'object', 'properties' => []]]];
    }

    public function test_sends_system_prompt_messages_tools_and_key_header(): void
    {
        Http::fake([self::URL.'*' => Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Olá!']]]]]])]);

        $response = $this->client()->generate('Regras.', [
            ['role' => 'user', 'text' => 'Olá'],
            ['role' => 'assistant', 'text' => 'Diz-me mais.'],
            ['role' => 'model_turn', 'turn' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'x', 'args' => []], 'thoughtSignature' => 'abc']]]],
            ['role' => 'tool_results', 'results' => [['name' => 'x', 'response' => ['ok' => true]]]],
        ], $this->tools());

        $this->assertSame('Olá!', $response->text);
        $this->assertFalse($response->wantsTools());

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->url() === self::URL.'modelo-principal:generateContent'
                && $request->hasHeader('x-goog-api-key', 'AQ.chave-de-teste')
                && $body['systemInstruction']['parts'][0]['text'] === 'Regras.'
                && $body['contents'][0] === ['role' => 'user', 'parts' => [['text' => 'Olá']]]
                && $body['contents'][1]['role'] === 'model'
                && $body['contents'][2]['parts'][0]['thoughtSignature'] === 'abc' // turno do modelo devolvido tal e qual
                && $body['contents'][3]['parts'][0]['functionResponse'] === ['name' => 'x', 'response' => ['ok' => true]]
                && $body['tools'][0]['functionDeclarations'][0]['name'] === 'propor_pacote'
                && $body['toolConfig']['functionCallingConfig']['mode'] === 'AUTO'
                && $body['generationConfig']['thinkingConfig']['thinkingLevel'] === 'minimal';
        });
    }

    public function test_parses_function_calls_and_skips_thought_parts(): void
    {
        Http::fake([self::URL.'*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => 'a pensar…', 'thought' => true],
            ['functionCall' => ['name' => 'propor_pacote', 'args' => ['itens' => [['id_equipamento' => 3, 'quantidade' => 2]]]], 'thoughtSignature' => 'sig'],
        ]]]]])]);

        $response = $this->client()->generate('Regras.', [['role' => 'user', 'text' => 'Olá']], $this->tools());

        $this->assertNull($response->text);
        $this->assertCount(1, $response->toolCalls);
        $this->assertSame('propor_pacote', $response->toolCalls[0]->name);
        $this->assertSame(3, $response->toolCalls[0]->args['itens'][0]['id_equipamento']);
        $this->assertSame('model', $response->turn['role']);
        $this->assertSame('sig', $response->turn['parts'][1]['thoughtSignature']);
    }

    public function test_blocked_answer_returns_no_text(): void
    {
        Http::fake([self::URL.'*' => Http::response(['promptFeedback' => ['blockReason' => 'SAFETY']])]);

        $response = $this->client()->generate('Regras.', [['role' => 'user', 'text' => 'Olá']], []);

        $this->assertNull($response->text);
        $this->assertFalse($response->wantsTools());
    }

    public function test_uses_the_fallback_model_when_overloaded(): void
    {
        Http::fake([
            self::URL.'modelo-principal:generateContent' => Http::response(['error' => ['message' => 'high demand']], 503),
            self::URL.'modelo-reserva:generateContent' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Da reserva.']]]]]]),
        ]);

        $this->assertSame('Da reserva.', $this->client()->generate('Regras.', [['role' => 'user', 'text' => 'Olá']], [])->text);
    }

    public function test_does_not_switch_model_in_the_middle_of_a_tool_loop(): void
    {
        Http::fake([self::URL.'*' => Http::response(['error' => ['message' => 'high demand']], 503)]);

        try {
            $this->client()->generate('Regras.', [
                ['role' => 'user', 'text' => 'Olá'],
                ['role' => 'model_turn', 'turn' => ['role' => 'model', 'parts' => []]],
            ], []);
            $this->fail('Devia ter lançado LlmUnavailableException.');
        } catch (LlmUnavailableException) {
            Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'modelo-reserva'));
        }
    }

    public function test_errors_become_llm_unavailable(): void
    {
        Http::fake([self::URL.'*' => Http::response(['error' => ['message' => 'API key not valid']], 400)]);

        $this->expectException(LlmUnavailableException::class);
        $this->expectExceptionMessage('HTTP 400 (API key not valid)');

        $this->client(fallback: null)->generate('Regras.', [['role' => 'user', 'text' => 'Olá']], []);
    }

    public function test_missing_key_never_calls_the_api(): void
    {
        Http::fake();

        try {
            $this->client(key: null)->generate('Regras.', [['role' => 'user', 'text' => 'Olá']], []);
            $this->fail('Devia ter lançado LlmUnavailableException.');
        } catch (LlmUnavailableException $e) {
            $this->assertStringContainsString('GEMINI_API_KEY', $e->getMessage());
            Http::assertNothingSent();
        }
    }
}
