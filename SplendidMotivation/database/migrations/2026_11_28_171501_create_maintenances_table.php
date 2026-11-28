<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')
                ->constrained('users');
            $table->foreignId('equipment_id')
                ->constrained('equipment');
            $table->integer('quantity')->default(1);
            $table->enum('type', ['preventive', 'corrective'])->default('corrective');
            $table->text('description');
            $table->enum('status', ['scheduled', 'in_progress', 'completed']);
            $table->dateTime('started_at');
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenances');
    }
};
