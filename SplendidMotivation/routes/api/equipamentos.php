<?php

use App\Http\Controllers\Api\V1\Equipamentos\CalendarioController;
use App\Http\Controllers\Api\V1\Equipamentos\CatalogoController;
use App\Http\Controllers\Api\V1\Equipamentos\CategoriaController;
use Illuminate\Support\Facades\Route;

// Leitura pública (visitantes e clientes; o Admin vê também as categorias ocultas)
Route::get('/catalogo', [CatalogoController::class, 'index'])->name('api.catalogo.index');
Route::get('/catalogo/{id}', [CatalogoController::class, 'show'])->whereNumber('id')->name('api.catalogo.show');
Route::get('/categorias', [CategoriaController::class, 'index'])->name('api.categorias.index');

// Gestão do catálogo e das categorias (Admin)
Route::middleware(['auth:api,web', 'role:admin'])->group(function () {
    Route::post('/catalogo', [CatalogoController::class, 'store'])->name('api.catalogo.store');
    Route::put('/catalogo/{id}', [CatalogoController::class, 'update'])->whereNumber('id')->name('api.catalogo.update');
    Route::delete('/catalogo/{id}', [CatalogoController::class, 'destroy'])->whereNumber('id')->name('api.catalogo.destroy');

    Route::post('/categorias', [CategoriaController::class, 'store'])->name('api.categorias.store');
    Route::put('/categorias/{id}', [CategoriaController::class, 'update'])->whereNumber('id')->name('api.categorias.update');
    Route::delete('/categorias/{id}', [CategoriaController::class, 'destroy'])->whereNumber('id')->name('api.categorias.destroy');

    // Calendário de disponibilidade de um equipamento (Admin · Disponibilidade)
    Route::get('/admin/equipamentos/{id}/calendario', CalendarioController::class)->whereNumber('id')->name('api.admin.equipamentos.calendario');
});
