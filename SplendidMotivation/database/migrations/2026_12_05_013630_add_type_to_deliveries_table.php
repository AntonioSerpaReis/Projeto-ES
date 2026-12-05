<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entregas e recolhas na mesma tabela: uma reserva com entrega ao local tem uma linha `delivery`
 * (levar o equipamento) e uma `collection` (ir buscá-lo no fim do aluguer).
 * As linhas que já existem ficam `delivery`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->enum('type', ['delivery', 'collection'])->default('delivery')->after('staff_id');
            $table->index(['staff_id', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropIndex(['staff_id', 'scheduled_at']);
            $table->dropColumn('type');
        });
    }
};
