<?php

use App\Http\Controllers\Api\V1\Utilizadores\PerfilController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:api,web')->group(function () {
    Route::get('/perfil', [PerfilController::class, 'show'])->name('api.perfil.show');
    Route::put('/perfil', [PerfilController::class, 'update'])->name('api.perfil.update');
});
