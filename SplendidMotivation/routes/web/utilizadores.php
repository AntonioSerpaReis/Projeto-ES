<?php

use App\Http\Controllers\Web\Utilizadores\CompletarPerfilController;
use App\Http\Controllers\Web\Utilizadores\PerfilController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/completar-perfil', [CompletarPerfilController::class, 'show'])->name('completar-perfil');
    Route::post('/completar-perfil', [CompletarPerfilController::class, 'store'])->name('completar-perfil.store');

    Route::get('/perfil', [PerfilController::class, 'edit'])->name('perfil');
    Route::put('/perfil', [PerfilController::class, 'update'])->name('perfil.update');
    Route::delete('/perfil', [PerfilController::class, 'destroy'])->name('perfil.destroy');
    Route::post('/perfil/foto', [PerfilController::class, 'updateAvatar'])->name('perfil.foto');
    Route::post('/perfil/password', [PerfilController::class, 'sendPasswordChange'])
        ->middleware('throttle:3,1')
        ->name('perfil.password');
});
