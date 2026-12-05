<?php

use App\Http\Controllers\Api\V1\Orcamento\AssistenteController;
use Illuminate\Support\Facades\Route;

// Assistente de orçamento com IA (orcamentoiaopenapi_1.yaml): só clientes (Staff/Admin recebem 403).
Route::middleware(['auth:api,web', 'role:user'])->prefix('assistente-ia')->group(function () {
    // Cada mensagem chama o LLM (custa dinheiro): no máximo 10 por minuto por utilizador.
    Route::post('/conversas', [AssistenteController::class, 'conversar'])
        ->middleware('throttle:10,1')
        ->name('api.assistente.conversas');
    Route::post('/adicionar-carrinho', [AssistenteController::class, 'adicionarCarrinho'])
        ->name('api.assistente.adicionar-carrinho');
});
