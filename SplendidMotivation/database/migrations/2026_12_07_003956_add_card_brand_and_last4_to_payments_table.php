<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca e últimos 4 dígitos do cartão ("Visa •••• 4242"), lidos do PaymentMethod do Stripe.
 * Nunca se guarda o número completo (PCI-DSS).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('card_brand', 20)->nullable()->after('payment_method');
            $table->char('card_last4', 4)->nullable()->after('card_brand');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['card_brand', 'card_last4']);
        });
    }
};
