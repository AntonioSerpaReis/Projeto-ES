<?php

use App\Http\Controllers\Web\Equipamentos\DisponibilidadeController;
use App\Http\Controllers\Web\Equipamentos\InventarioController;
use App\Http\Controllers\Web\Equipamentos\ManutencaoController;
use App\Http\Controllers\Web\Pagamentos\AdminAcertosController;
use App\Http\Controllers\Web\Relatorios\RelatoriosController;
use App\Http\Controllers\Web\Utilizadores\GestaoUtilizadoresController;
use Illuminate\Support\Facades\Route;

/*
| Área do Admin (/admin): só o papel admin. Staff e cliente recebem 403.
*/
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [RelatoriosController::class, 'dashboard'])->name('dashboard');
    Route::get('/inventario', [InventarioController::class, 'inventario'])->name('inventario');
    Route::post('/inventario/{equipment}/fotos', [InventarioController::class, 'fotos'])->name('inventario.fotos');
    Route::get('/disponibilidade', DisponibilidadeController::class)->name('disponibilidade');
    Route::get('/manutencao', [ManutencaoController::class, 'index'])->name('manutencao');
    Route::get('/relatorios', [RelatoriosController::class, 'financeiros'])->name('relatorios');
    Route::get('/acertos', AdminAcertosController::class)->name('acertos');
    Route::get('/utilizadores', GestaoUtilizadoresController::class)->name('utilizadores');
});
