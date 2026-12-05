<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Caução no cartão (Stripe): uma cativação só vale cerca de 7 dias (5 nas cobranças sem o cliente
     * presente), por isso guarda-se o cartão do cliente para cativar perto da data e renovar a
     * cativação durante o aluguer. Ver App\Services\Pagamentos\CaucaoService.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('gateway_customer_id')->nullable()->after('transaction_reference');
            $table->string('gateway_payment_method_id')->nullable()->after('gateway_customer_id');
            // Caução adiada: dia em que é cativada (a reserva começa depois da validade de uma cativação).
            $table->date('authorize_on')->nullable()->after('gateway_payment_method_id');
            // Quando a cativação atual foi feita (renova-se antes de expirar).
            $table->timestamp('authorized_at')->nullable()->after('authorize_on');
            // Caução capturada no acerto final (com danos).
            $table->timestamp('captured_at')->nullable()->after('authorized_at');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['gateway_customer_id', 'gateway_payment_method_id', 'authorize_on', 'authorized_at', 'captured_at']);
        });
    }
};
