<?php

namespace App\Support\Llm;

/**
 * Resposta do LLM: texto final e/ou chamadas a ferramentas.
 * `turn` é o turno do modelo no formato do fornecedor, para voltar a enviá-lo tal e qual
 * no pedido seguinte (alguns modelos exigem as assinaturas de raciocínio intactas).
 */
final readonly class LlmResponse
{
    /**
     * @param  array<int, LlmToolCall>  $toolCalls
     */
    public function __construct(
        public ?string $text,
        public array $toolCalls = [],
        public mixed $turn = null,
    ) {}

    public function wantsTools(): bool
    {
        return $this->toolCalls !== [];
    }
}
