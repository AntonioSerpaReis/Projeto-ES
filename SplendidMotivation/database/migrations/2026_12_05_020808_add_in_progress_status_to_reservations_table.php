<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Estado `in_progress` ("Em curso"): o equipamento está com o cliente (levantado no armazém ou entregue
 * no local) até à devolução. Fluxo: pending → confirmed → in_progress → completed, ou cancelled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->enum('status', ['pending', 'confirmed', 'in_progress', 'cancelled', 'completed'])
                ->default('pending')
                ->change();
        });
    }

    public function down(): void
    {
        // As reservas em curso voltam a "confirmed" antes de tirar o valor do enum.
        DB::table('reservations')->where('status', 'in_progress')->update(['status' => 'confirmed']);

        Schema::table('reservations', function (Blueprint $table) {
            $table->enum('status', ['pending', 'confirmed', 'cancelled', 'completed'])
                ->default('pending')
                ->change();
        });
    }
};
