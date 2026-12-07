<?php

use App\Http\Controllers\Web\E2e\LoginController;
use Illuminate\Support\Facades\Route;

/*
| Só para os testes E2E (config/e2e.php): este ficheiro nem é carregado fora de E2E_MODE.
*/
Route::get('/_e2e/login/{role}', LoginController::class)
    ->whereIn('role', array_keys(LoginController::EMAILS))
    ->name('e2e.login');
