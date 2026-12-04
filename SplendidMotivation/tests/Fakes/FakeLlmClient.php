<?php

namespace Tests\Fakes;

use App\Contracts\LlmClient;
use App\Exceptions\Orcamento\LlmUnavailableException;
use App\Support\Llm\LlmResponse;
use App\Support\Llm\LlmToolCall;
use PHPUnit\Framework\Assert;

/**
 * LLM falso para os testes: devolve respostas em fila e guarda os pedidos recebidos.
 * Nunca se chama o fornecedor verdadeiro nos testes.
 */
class FakeLlmClient implements LlmClient
{
    /** @var array<int, LlmResponse|LlmUnavailableException> */
    private array $queue = [];

    /** @var array<int, array{system: string, messages: array, tools: array}> */
    public array $requests = [];

    public function replyText(string $text): self
    {
        $this->queue[] = new LlmResponse($text);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $args
     */
    public function callTool(string $name, array $args, ?string $text = null): self
    {
        $this->queue[] = new LlmResponse($text, [new LlmToolCall($name, $args)], ['role' => 'model', 'parts' => [['functionCall' => ['name' => $name]]]]);

        return $this;
    }

    public function fail(): self
    {
        $this->queue[] = new LlmUnavailableException('Gemini: HTTP 503 (sobrecarregado).');

        return $this;
    }

    public function generate(string $system, array $messages, array $tools): LlmResponse
    {
        $this->requests[] = compact('system', 'messages', 'tools');

        $next = array_shift($this->queue) ?? Assert::fail('O LLM falso não tem mais respostas em fila.');

        if ($next instanceof LlmUnavailableException) {
            throw $next;
        }

        return $next;
    }

    /** Todo o texto enviado ao LLM (sistema + mensagens + resultados das ferramentas). */
    public function sentText(): string
    {
        return json_encode($this->requests, JSON_UNESCAPED_UNICODE) ?: '';
    }

    /**
     * Resultados de ferramentas enviados no pedido N (0 = primeiro).
     *
     * @return array<int, array{name: string, response: array}>
     */
    public function toolResultsIn(int $request): array
    {
        $last = collect($this->requests[$request]['messages'] ?? [])->last(fn ($m) => $m['role'] === 'tool_results');

        return $last['results'] ?? [];
    }
}
