<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Webhooks dos gateways de pagamento já processados (Stripe, Eupago): os gateways repetem os
     * envios, por isso o mesmo evento só é aplicado uma vez (consumidor idempotente).
     */
    public function up(): void
    {
        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('event_id');
            $table->string('type', 50);
            $table->foreignId('reservations_id')->nullable()->constrained('reservations');
            $table->timestamp('processed_at');
            $table->timestamps();

            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
    }
};
