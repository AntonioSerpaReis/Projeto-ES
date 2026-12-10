<?php

use App\Http\Controllers\Web\Equipamentos\CatalogoController;
use App\Http\Controllers\Web\Equipamentos\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/catalogo', [CatalogoController::class, 'index'])->name('catalogo');
Route::get('/catalogo/{equipment}', [CatalogoController::class, 'show'])->name('catalogo.show');

// Textos legais (rodapé e caixa "Aceito os Termos..." do Completar perfil).
Route::inertia('/termos', 'Publico/Termos')->name('termos');
Route::inertia('/privacidade', 'Publico/Privacidade')->name('privacidade');
