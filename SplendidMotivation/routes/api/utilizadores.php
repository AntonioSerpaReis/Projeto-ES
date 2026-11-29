<?php

use App\Http\Controllers\Api\V1\Utilizadores\PerfilController;
use App\Http\Controllers\Api\V1\Utilizadores\UtilizadoresController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:api,web')->group(function () {
    Route::get('/perfil', [PerfilController::class, 'show'])->name('api.perfil.show');
    Route::put('/perfil', [PerfilController::class, 'update'])->name('api.perfil.update');

    // Gestão de utilizadores (Admin). As contas desativadas também se veem e reativam.
    Route::middleware('role:admin')->group(function () {
        Route::get('/utilizadores', [UtilizadoresController::class, 'index'])->name('api.utilizadores.index');
        Route::get('/utilizadores/{user}', [UtilizadoresController::class, 'show'])->withTrashed()->name('api.utilizadores.show');
        Route::put('/utilizadores/{user}', [UtilizadoresController::class, 'update'])->withTrashed()->name('api.utilizadores.update');
        Route::delete('/utilizadores/{user}', [UtilizadoresController::class, 'destroy'])->withTrashed()->name('api.utilizadores.destroy');
    });
});
