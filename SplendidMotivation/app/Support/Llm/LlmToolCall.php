<?php

namespace App\Support\Llm;

final readonly class LlmToolCall
{
    /**
     * @param  array<string, mixed>  $args
     */
    public function __construct(
        public string $name,
        public array $args = [],
    ) {}
}
