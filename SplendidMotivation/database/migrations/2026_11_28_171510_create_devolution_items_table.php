<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devolution_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')
                ->constrained('equipment');
            $table->foreignId('devolutions_id')
                ->constrained('devolutions');
            $table->enum('condition_status', ['good', 'damaged'])->default('good');
            $table->integer('quantity');
            $table->text('damage_type')->nullable();
            $table->string('damage_notes')->nullable();
            $table->enum('severity', ['low', 'medium', 'high'])->nullable();
            $table->string('damage_photo_url')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devolution_items');
    }
};
