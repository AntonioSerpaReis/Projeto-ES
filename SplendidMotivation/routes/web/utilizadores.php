<?php

use App\Http\Controllers\Web\Utilizadores\CompletarPerfilController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/completar-perfil', [CompletarPerfilController::class, 'show'])->name('completar-perfil');
    Route::post('/completar-perfil', [CompletarPerfilController::class, 'store'])->name('completar-perfil.store');
});
