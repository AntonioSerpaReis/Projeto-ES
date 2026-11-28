<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete(); // histórico financeiro não se apaga em cascata
            $table->decimal('total_amount', 10, 2);
            $table->enum('status', ['pending', 'confirmed', 'cancelled', 'completed'])
                ->default('pending')
                ->index();
            $table->enum('delivery_method', ['pickup', 'delivery'])->default('pickup');
            $table->dateTime('pickup_datetime')->nullable();
            $table->text('delivery_address')->nullable();
            $table->timestamp('expires_at')->nullable()->index(); // bloqueio de checkout de 15 min
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
