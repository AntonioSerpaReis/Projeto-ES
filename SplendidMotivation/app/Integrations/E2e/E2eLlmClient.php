<?php

namespace App\Integrations\E2e;

use App\Contracts\LlmClient;
use App\Support\Llm\LlmResponse;
use App\Support\Llm\LlmToolCall;

/**
 * LLM falso e determinístico para os testes E2E (LLM_DRIVER=e2e, só em local/testing): na 1.ª volta
 * pesquisa o catálogo; com os resultados, propõe 1 unidade do primeiro equipamento entre daqui a 30 e
 * 32 dias. O servidor valida a proposta como faria com a Gemini (stock, preços, orçamento).
 */
class E2eLlmClient implements LlmClient
{
    public function generate(string $system, array $messages, array $tools): LlmResponse
    {
        $results = collect($messages)->last(fn ($m) => ($m['role'] ?? null) === 'tool_results');

        if ($results === null) {
            return new LlmResponse(null, [new LlmToolCall('pesquisar_equipamentos', [])], ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'pesquisar_equipamentos']]]]);
        }

        $id = self::firstId($results['results'] ?? []);

        if ($id === null) {
            return new LlmResponse('Não encontrei equipamentos disponíveis no catálogo.');
        }

        return new LlmResponse(null, [new LlmToolCall('propor_pacote', [
            'data_inicio' => now()->addDays(30)->toDateString(),
            'data_fim' => now()->addDays(32)->toDateString(),
            'itens' => [['id_equipamento' => $id, 'quantidade' => 1]],
            'etiquetas' => ['Teste E2E'],
            'nota' => 'Proposta gerada pelo assistente de teste.',
            'mensagem' => 'Aqui está a minha proposta para o teu evento.',
        ])], ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'propor_pacote']]]]);
    }

    /** Primeiro `id` de equipamento encontrado nas respostas das ferramentas. */
    private static function firstId(mixed $value): ?int
    {
        if (! is_array($value)) {
            return null;
        }

        if (isset($value['id']) && is_int($value['id'])) {
            return $value['id'];
        }

        foreach ($value as $child) {
            if (($id = self::firstId($child)) !== null) {
                return $id;
            }
        }

        return null;
    }
}
