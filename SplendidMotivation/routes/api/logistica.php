<?php

use App\Http\Controllers\Api\V1\Logistica\DevolucoesController;
use App\Http\Controllers\Api\V1\Logistica\EntregasStaffController;
use App\Http\Controllers\Api\V1\Logistica\LevantamentosController;
use App\Http\Controllers\Api\V1\Logistica\ManutencoesController;
use App\Http\Controllers\Api\V1\Logistica\MapasController;
use App\Http\Controllers\Api\V1\Logistica\MovimentosController;
use Illuminate\Support\Facades\Route;

// Logística (logisticaopenapi_2.yaml). Mapas: moradas e rota de entrega, para qualquer utilizador autenticado.
Route::middleware(['auth:api,web', 'throttle:30,1'])->prefix('mapas')->group(function () {
    Route::get('/moradas', [MapasController::class, 'moradas'])->name('api.mapas.moradas');
    Route::get('/rota', [MapasController::class, 'rota'])->name('api.mapas.rota');
});

// Painel de entregas do Staff: só as entregas atribuídas a quem pede (RGPD), pela ordem do caminho mais curto.
// Com limite de pedidos: `?refresh=1` ignora a cache e gasta quota do OpenRouteService.
Route::middleware(['auth:api,web', 'role:staff,admin', 'throttle:60,1'])->prefix('staff/entregas')->group(function () {
    Route::get('/', [EntregasStaffController::class, 'index'])->name('api.staff.entregas.index');
    Route::get('/{id}', [EntregasStaffController::class, 'show'])->whereNumber('id')->name('api.staff.entregas.show');
    Route::post('/{id}/inicio', [EntregasStaffController::class, 'inicio'])->whereNumber('id')->name('api.staff.entregas.inicio');
    Route::post('/{id}/concluido', [EntregasStaffController::class, 'concluido'])->whereNumber('id')->name('api.staff.entregas.concluido');
    Route::post('/{id}/problema', [EntregasStaffController::class, 'problema'])->whereNumber('id')->name('api.staff.entregas.problema');
});

// Armazém (Staff e Admin): movimentos do dia, levantamento e devolução (com avarias, manutenção e acerto da caução)
// e manutenções dos equipamentos.
Route::middleware(['auth:api,web', 'role:staff,admin'])->group(function () {
    Route::get('/movimentos', [MovimentosController::class, 'index'])->name('api.movimentos.index');
    Route::get('/manutencoes', [ManutencoesController::class, 'index'])->name('api.manutencoes.index');
    Route::post('/manutencoes', [ManutencoesController::class, 'store'])->name('api.manutencoes.store');
    Route::post('/manutencoes/{id}/concluir', [ManutencoesController::class, 'concluir'])->whereNumber('id')->name('api.manutencoes.concluir');
    Route::post('/reservas/{id}/levantamento', [LevantamentosController::class, 'store'])->whereNumber('id')->name('api.reservas.levantamento.store');
    Route::post('/reservas/{id}/devolucao', [DevolucoesController::class, 'store'])->whereNumber('id')->name('api.reservas.devolucao.store');
});
