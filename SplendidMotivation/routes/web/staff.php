<?php

use App\Http\Controllers\Web\Logistica\OperacoesController;
use App\Http\Controllers\Web\Notificacoes\NotificacoesController;
use App\Http\Controllers\Web\Reservas\ReservaStaffController;
use Illuminate\Support\Facades\Route;

/*
| Área do Staff (/ops): staff e admin. O cliente (`user`) recebe 403.
*/
Route::middleware(['auth', 'role:staff,admin'])->prefix('ops')->name('ops.')->group(function () {
    Route::get('/levantamentos', [OperacoesController::class, 'levantamentos'])->name('levantamentos');
    Route::get('/levantamentos/{reservation}', [OperacoesController::class, 'levantamento'])
        ->whereNumber('reservation')
        ->name('levantamentos.show');
    Route::get('/devolucoes', [OperacoesController::class, 'devolucoes'])->name('devolucoes');
    Route::get('/devolucoes/{rental}', [OperacoesController::class, 'devolucao'])
        ->whereNumber('rental')
        ->name('devolucoes.show');

    // Com limite: `?refresh=1` ignora a cache e gasta quota do OpenRouteService.
    Route::get('/entregas', [OperacoesController::class, 'entregas'])->middleware('throttle:60,1')->name('entregas');
    Route::get('/recolhas', [OperacoesController::class, 'recolhas'])->middleware('throttle:60,1')->name('recolhas');
    Route::get('/entregas/{delivery}', [OperacoesController::class, 'entrega'])
        ->whereNumber('delivery')
        ->name('entregas.show');

    Route::get('/notificacoes', [NotificacoesController::class, 'staff'])->name('notificacoes');

    // Reserva aberta a partir das notificações (só leitura).
    Route::get('/reservas/{reservation}', ReservaStaffController::class)
        ->whereNumber('reservation')
        ->name('reservas.show');
});
