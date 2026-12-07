<?php

use App\Http\Controllers\Api\V1\Pagamentos\FaturaController;
use App\Http\Controllers\Api\V1\Reservas\ReservasController;
use Illuminate\Support\Facades\Route;

// Reservas do utilizador autenticado (reservasopenapi_1.yaml). A criação é no POST /checkout (Pagamentos).
Route::middleware('auth:api,web')->group(function () {
    Route::get('/reservas', [ReservasController::class, 'index'])->name('api.reservas.index');
    Route::get('/reservas/{id}', [ReservasController::class, 'show'])->whereNumber('id')->name('api.reservas.show');
    Route::post('/reservas/{id}/cancelar', [ReservasController::class, 'cancel'])->whereNumber('id')->name('api.reservas.cancelar');
    Route::get('/reservas/{id}/levantamento', [ReservasController::class, 'pickup'])->whereNumber('id')->name('api.reservas.levantamento');

    // Fatura: servida pela Pagamentos API
    Route::get('/reservas/{id}/fatura', [FaturaController::class, 'show'])->whereNumber('id')->name('api.reservas.fatura');
    Route::get('/reservas/{id}/fatura/pdf', [FaturaController::class, 'pdf'])->whereNumber('id')->name('api.reservas.fatura.pdf');
});
