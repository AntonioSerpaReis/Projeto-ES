<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `equipment.specs` passa de JSON para texto (continua a guardar JSON, com cast `array` no model).
 * A coluna JSON do MySQL reordena as chaves (por tamanho e alfabeto), e a ordem das especificações
 * conta: as 3 primeiras formam o resumo do cartão e a tabela do detalhe segue a ordem do Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->text('specs')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->json('specs')->nullable()->change();
        });
    }
};
