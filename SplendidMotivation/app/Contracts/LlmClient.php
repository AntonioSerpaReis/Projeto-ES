<?php

namespace App\Contracts;

use App\Exceptions\Orcamento\LlmUnavailableException;
use App\Support\Llm\LlmResponse;

/**
 * Modelo de linguagem do Assistente de Orçamento (IA API no diagrama de arquitetura).
 * Implementação em app/Integrations/Llm; nos testes usa-se um falso.
 *
 * Mensagens (formato neutro, igual para qualquer fornecedor):
 * - ['role' => 'user'|'assistant', 'text' => string]
 * - ['role' => 'model_turn', 'turn' => mixed]  turno do modelo com chamadas a ferramentas (LlmResponse::$turn, devolvido tal e qual)
 * - ['role' => 'tool_results', 'results' => [['name' => string, 'response' => array], ...]]
 *
 * Ferramentas: [['name' => string, 'description' => string, 'parameters' => JSON Schema], ...]
 */
interface LlmClient
{
    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array{name: string, description: string, parameters: array<string, mixed>}>  $tools
     *
     * @throws LlmUnavailableException o fornecedor falhou, demorou demais ou não está configurado
     */
    public function generate(string $system, array $messages, array $tools): LlmResponse;
}
