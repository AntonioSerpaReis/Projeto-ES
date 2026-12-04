<?php

/*
|--------------------------------------------------------------------------
| LLM do Assistente de Orçamento (orcamentoiaopenapi_1.yaml)
|--------------------------------------------------------------------------
| A chave fica só no servidor. O fornecedor está atrás de App\Contracts\LlmClient
| (implementação em app/Integrations/Llm), ligado no AppServiceProvider.
*/

return [

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    ],

    // Flash-Lite: responde em 1-3 s e chega para escolher do catálogo (o Flash completo demorava 15-35 s). Lista dos disponíveis para a chave: GET /v1beta/models.
    'model' => env('LLM_MODEL', 'gemini-3.5-flash-lite'),

    // Usado quando o principal está sobrecarregado (503) ou sem quota (429). Vazio = sem reserva.
    'fallback_model' => env('LLM_FALLBACK_MODEL', 'gemini-flash-lite-latest'),

    // Raciocínio do modelo antes de responder (minimal, low, medium, high): mais = mais lento e mais caro.
    'thinking_level' => env('LLM_THINKING_LEVEL', 'minimal'),

    // Segundos por pedido ao LLM. Se passar, o assistente responde 503 e o resto do site continua.
    'timeout' => (int) env('LLM_TIMEOUT', 30),

    // Máximo de chamadas às ferramentas (pesquisar, disponibilidade, propor) por mensagem do cliente.
    'max_tool_steps' => (int) env('LLM_MAX_TOOL_STEPS', 6),

];
