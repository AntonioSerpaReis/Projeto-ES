<?php

use App\Jobs\Reservas\ExpirePendingReservations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Reservas: cancela as reservas `pending` cujo bloqueio do checkout expirou sem pagamento.
Schedule::job(new ExpirePendingReservations)->everyMinute()->withoutOverlapping();
