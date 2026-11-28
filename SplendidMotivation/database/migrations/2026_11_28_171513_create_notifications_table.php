<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('users_id')
                ->constrained('users');
            $table->foreignId('reservations_id')
                ->nullable()
                ->constrained('reservations');
            $table->enum('type', ['reservation', 'reminder', 'deposit', 'catalog', 'delivery', 'pickup']);
            $table->string('title');
            $table->text('message');
            $table->tinyInteger('is_read')->nullable()->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};