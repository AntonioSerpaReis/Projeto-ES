<?php

use App\Http\Controllers\Api\V1\Logistica\RotaEntregasController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:staff,admin'])
    ->prefix('v1/staff')
    ->group(function () {
        Route::post('/entregas/rota', RotaEntregasController::class)
            ->name('api.v1.staff.entregas.rota');
    });
