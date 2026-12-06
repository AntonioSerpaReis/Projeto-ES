<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Quando foram publicados os lembretes `schedule.reservation_starting` (véspera do início) e
     * `schedule.reservation_ending` (último dia), para o scheduler não os repetir a cada 10 minutos.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('start_reminder_sent_at')->nullable()->after('expires_at');
            $table->timestamp('end_reminder_sent_at')->nullable()->after('start_reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['start_reminder_sent_at', 'end_reminder_sent_at']);
        });
    }
};
