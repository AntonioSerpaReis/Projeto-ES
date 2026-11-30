<?php

use App\Http\Controllers\Api\V1\Equipamentos\CatalogoController;
use Illuminate\Support\Facades\Route;

// routes/api/equipamentos.php — adicionar em routes/api.php:  require __DIR__.'/api/equipamentos.php';

// Leitura pública (visitantes e clientes)
Route::get('/catalogo', [CatalogoController::class, 'index'])->name('api.catalogo.index');
Route::get('/catalogo/{id}', [CatalogoController::class, 'show'])->whereNumber('id')->name('api.catalogo.show');

// Gestão do catálogo (Admin)
Route::middleware(['auth:api,web', 'role:admin'])->group(function () {
    Route::post('/catalogo', [CatalogoController::class, 'store'])->name('api.catalogo.store');
    Route::put('/catalogo/{id}', [CatalogoController::class, 'update'])->whereNumber('id')->name('api.catalogo.update');
    Route::delete('/catalogo/{id}', [CatalogoController::class, 'destroy'])->whereNumber('id')->name('api.catalogo.destroy');
});
