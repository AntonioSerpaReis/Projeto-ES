<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Taxa de atraso calculada pelo servidor na devolução (dias de atraso × preço diário). Uma taxa do
 * Staff acima deste valor passa pelo Admin antes de chegar ao cliente. Null nos acertos antigos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deposit_settlements', function (Blueprint $table) {
            $table->decimal('suggested_late_fee', 10, 2)->nullable()->after('proposed_damage_fee');
        });
    }

    public function down(): void
    {
        Schema::table('deposit_settlements', function (Blueprint $table) {
            $table->dropColumn('suggested_late_fee');
        });
    }
};
