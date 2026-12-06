<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Eventos do RabbitMQ já tratados por cada consumidor (ex.: `notificacoes.alertar`): o RabbitMQ
     * entrega "pelo menos uma vez", por isso o mesmo `id` só produz efeitos uma vez (consumidor idempotente).
     */
    public function up(): void
    {
        Schema::create('processed_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id');
            $table->string('consumer', 100);
            $table->string('type', 100);
            $table->timestamp('processed_at');

            $table->unique(['event_id', 'consumer']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processed_events');
    }
};
