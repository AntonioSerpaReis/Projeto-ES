<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')
                ->constrained('reservations')
                ->cascadeOnDelete();
            $table->foreignId('equipment_id')
                ->constrained('equipment')
                ->restrictOnDelete();
            $table->integer('quantity')->default(1);
            $table->decimal('price_per_day', 10, 2);
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();

            // consulta anti double-booking
            $table->index(['equipment_id', 'start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_items');
    }
};
