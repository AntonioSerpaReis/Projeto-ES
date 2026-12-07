<?php

use App\Jobs\Logistica\PublicarVesperaEntregas;
use App\Jobs\Pagamentos\ConcluirAcertosVencidos;
use App\Jobs\Pagamentos\ManterCaucoesCartao;
use App\Jobs\Pagamentos\ProcessarReembolsosPendentes;
use App\Jobs\Reservas\ExpirePendingReservations;
use App\Jobs\Reservas\PublicarLembretesReservas;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Reservas: cancela as reservas `pending` cujo bloqueio do checkout expirou sem pagamento.
Schedule::job(new ExpirePendingReservations)->everyMinute()->withoutOverlapping();

// Reservas: publica no RabbitMQ os lembretes schedule.* (véspera do início e último dia da reserva).
Schedule::job(new PublicarLembretesReservas)->everyTenMinutes()->withoutOverlapping();

// Logística: às 18h (Açores) avisa cada colaborador das entregas e recolhas de amanhã (schedule.deliveries_tomorrow).
Schedule::job(new PublicarVesperaEntregas)->dailyAt('18:00')->timezone((string) config('app.display_timezone'));

// Pagamentos: cativa as cauções no cartão adiadas e renova as que estão perto de expirar.
Schedule::job(new ManterCaucoesCartao)->hourly()->withoutOverlapping();

// Pagamentos: fecha os acertos da caução cujo prazo para contestar terminou (captura e liberta o resto).
Schedule::job(new ConcluirAcertosVencidos)->everyTenMinutes()->withoutOverlapping();

// Pagamentos: volta a tentar os reembolsos que ficaram pendentes no gateway.
Schedule::job(new ProcessarReembolsosPendentes)->everyFifteenMinutes()->withoutOverlapping();
