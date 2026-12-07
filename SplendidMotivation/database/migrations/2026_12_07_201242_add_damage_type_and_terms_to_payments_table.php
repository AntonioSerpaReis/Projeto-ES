<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - `type = damage`: pagamento, pelo cliente, do que ficou em dívida depois do acerto da caução
 *   (atraso e danos acima da caução). Nunca é cobrado automaticamente.
 * - `terms_accepted_at`: quando o cliente autorizou, no checkout, a cobrança de danos comprovados e do
 *   atraso até ao valor da caução.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE payments MODIFY type ENUM('payment', 'deposit', 'refund', 'damage') NOT NULL");

        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('terms_accepted_at')->nullable()->after('captured_at');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('terms_accepted_at');
        });

        DB::statement("UPDATE payments SET type = 'deposit' WHERE type = 'damage'");
        DB::statement("ALTER TABLE payments MODIFY type ENUM('payment', 'deposit', 'refund') NOT NULL");
    }
};
