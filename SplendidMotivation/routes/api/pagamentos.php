<?php

use App\Http\Controllers\Api\V1\Pagamentos\CarrinhoController;
use App\Http\Controllers\Api\V1\Pagamentos\CheckoutController;
use App\Http\Controllers\Api\V1\Pagamentos\PagamentoController;
use App\Http\Controllers\Api\V1\Pagamentos\WebhookController;
use App\Http\Middleware\StartSessionForFirstPartyApi;
use Illuminate\Support\Facades\Route;

// Carrinho, checkout e pagamento (pagamentosopenapi_1.yaml): só clientes (Staff/Admin recebem 403).
Route::middleware(['auth:api,web', 'role:user'])->group(function () {
    Route::get('/carrinho', [CarrinhoController::class, 'index'])->name('api.carrinho.index');
    Route::post('/carrinho', [CarrinhoController::class, 'store'])->name('api.carrinho.store');
    Route::patch('/carrinho/{id}', [CarrinhoController::class, 'update'])->whereNumber('id')->name('api.carrinho.update');
    Route::delete('/carrinho/{id}', [CarrinhoController::class, 'destroy'])->whereNumber('id')->name('api.carrinho.destroy');

    Route::get('/checkout', [CheckoutController::class, 'show'])->name('api.checkout.show');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('api.checkout.store');

    Route::post('/checkout/pagamento', [PagamentoController::class, 'pay'])
        ->middleware('throttle:10,1')
        ->name('api.checkout.pagamento');
    Route::get('/checkout/sucesso/{id}', [PagamentoController::class, 'success'])->whereNumber('id')->name('api.checkout.sucesso');
});

// Webhooks dos gateways: sem sessão nem CSRF (a autenticação é a assinatura de cada pedido).
Route::prefix('pagamentos/webhooks')
    ->withoutMiddleware(StartSessionForFirstPartyApi::class)
    ->middleware('throttle:120,1')
    ->group(function () {
        Route::post('/stripe', [WebhookController::class, 'stripe'])->name('api.pagamentos.webhooks.stripe');
        Route::post('/eupago', [WebhookController::class, 'eupago'])->name('api.pagamentos.webhooks.eupago');
    });
