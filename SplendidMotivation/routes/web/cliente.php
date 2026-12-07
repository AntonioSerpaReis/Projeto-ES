<?php

use App\Http\Controllers\Web\Notificacoes\NotificacoesController;
use App\Http\Controllers\Web\Orcamento\OrcamentoController;
use App\Http\Controllers\Web\Pagamentos\AcertoController;
use App\Http\Controllers\Web\Pagamentos\FaturaController;
use App\Http\Controllers\Web\Pagamentos\MetodosPagamentoController;
use App\Http\Controllers\Web\Reservas\CarrinhoController;
use App\Http\Controllers\Web\Reservas\CheckoutController;
use App\Http\Controllers\Web\Reservas\HistoricoController;
use Illuminate\Support\Facades\Route;

/*
| Área do cliente: só o papel `user` (o staff e o admin têm as suas áreas em /ops e /admin).
*/
Route::middleware(['auth', 'role:user'])->group(function () {
    Route::get('/carrinho', CarrinhoController::class)->name('carrinho');

    Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
    Route::get('/checkout/pagamento', [CheckoutController::class, 'payment'])->name('checkout.pagamento');
    Route::get('/checkout/confirmado', [CheckoutController::class, 'confirmed'])->name('checkout.confirmado');

    Route::get('/reservas', HistoricoController::class)->name('reservas');
    Route::get('/reservas/{reservation}/fatura', FaturaController::class)
        ->whereNumber('reservation')
        ->name('reservas.fatura');

    Route::get('/reservas/{reservation}/acerto', AcertoController::class)
        ->whereNumber('reservation')
        ->name('reservas.acerto');

    Route::get('/metodos-pagamento', MetodosPagamentoController::class)->name('metodos-pagamento');

    Route::get('/notificacoes', [NotificacoesController::class, 'client'])->name('notificacoes');
    Route::get('/orcamento', OrcamentoController::class)->name('orcamento');
});
