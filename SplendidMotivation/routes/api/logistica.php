<?php

use App\Http\Controllers\Api\V1\Logistica\MapasController;
use Illuminate\Support\Facades\Route;

// Logística (logisticaopenapi_2.yaml). Mapas: moradas e rota de entrega, para qualquer utilizador autenticado.
Route::middleware(['auth:api,web', 'throttle:30,1'])->prefix('mapas')->group(function () {
    Route::get('/moradas', [MapasController::class, 'moradas'])->name('api.mapas.moradas');
    Route::get('/rota', [MapasController::class, 'rota'])->name('api.mapas.rota');
});
