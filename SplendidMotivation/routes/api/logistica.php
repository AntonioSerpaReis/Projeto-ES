<?php

use App\Http\Controllers\Api\V1\Logistica\EntregasStaffController;
use App\Http\Controllers\Api\V1\Logistica\MapasController;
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
    Route::post('/{id}/concluido', [EntregasStaffController::class, 'concluido'])->whereNumber('id')->name('api.staff.entregas.concluido');
    Route::post('/{id}/problema', [EntregasStaffController::class, 'problema'])->whereNumber('id')->name('api.staff.entregas.problema');
});
