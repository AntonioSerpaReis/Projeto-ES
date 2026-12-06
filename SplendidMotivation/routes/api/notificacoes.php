<?php

use App\Http\Controllers\Api\V1\Notificacoes\NotificacoesController;
use Illuminate\Support\Facades\Route;

// Notificações do utilizador autenticado (auth_notificacoesopenapi_1.yaml): clientes, Staff e Admin.
Route::middleware('auth:api,web')->group(function () {
    Route::get('/notificacoes', [NotificacoesController::class, 'index'])->name('api.notificacoes.index');
    Route::patch('/notificacoes/{id}/ler', [NotificacoesController::class, 'markRead'])->whereNumber('id')->name('api.notificacoes.ler');
    Route::post('/notificacoes/ler-todas', [NotificacoesController::class, 'markAllRead'])->name('api.notificacoes.ler-todas');
});
