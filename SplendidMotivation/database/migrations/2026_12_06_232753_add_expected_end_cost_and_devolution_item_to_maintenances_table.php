<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manutenções (ecrã 22): data prevista de fim ("Previsão"), custo da reparação/revisão ("Custo do mês")
 * e a avaria da devolução que a abriu ("Avarias por resolver").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenances', function (Blueprint $table) {
            $table->dateTime('expected_end_at')->nullable()->after('started_at');
            $table->decimal('cost', 10, 2)->nullable()->after('completed_at');
            $table->foreignId('devolution_item_id')->nullable()->after('equipment_id')
                ->constrained('devolution_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('maintenances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('devolution_item_id');
            $table->dropColumn(['expected_end_at', 'cost']);
        });
    }
};
