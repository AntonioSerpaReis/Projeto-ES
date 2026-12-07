<?php

use App\Http\Controllers\Api\V1\Relatorios\DashboardController;
use App\Http\Controllers\Api\V1\Relatorios\RelatoriosFinanceirosController;
use Illuminate\Support\Facades\Route;

// Relatórios (relatoriosopenapi_1.yaml): só o Admin.
Route::middleware(['auth:api,web', 'role:admin'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('api.dashboard');
    Route::get('/relatorios-financeiros', [RelatoriosFinanceirosController::class, 'index'])->name('api.relatorios.index');
    Route::get('/relatorios-financeiros/export/csv', [RelatoriosFinanceirosController::class, 'csv'])->name('api.relatorios.csv');
    Route::get('/relatorios-financeiros/export/pdf', [RelatoriosFinanceirosController::class, 'pdf'])->name('api.relatorios.pdf');
});
