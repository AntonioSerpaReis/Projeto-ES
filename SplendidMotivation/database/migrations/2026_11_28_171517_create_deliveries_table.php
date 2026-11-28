<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservations_id')
                ->constrained('reservations');
            $table->foreignId('staff_id')
                ->constrained('users');
            $table->tinyInteger('is_delivered')->default(0);
            $table->text('address');
            $table->string('postal_code', 20);
            $table->string('city');
            $table->decimal('latitude', 10, 2);
            $table->decimal('longitude', 10, 2);
            $table->dateTime('scheduled_at');
            $table->dateTime('completed_at')->nullable();
            $table->decimal('delivery_fee', 10, 2);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};