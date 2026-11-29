<?php

use App\Http\Controllers\Web\Equipamentos\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
