<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rentals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')
                ->constrained('users');
            $table->foreignId('reservation_id')
                ->constrained('reservations')
                ->cascadeOnDelete()
                ->unique(); // um levantamento por reserva (hasOne)
            $table->timestamp('picked_up_at')->nullable();
            $table->enum('status', ['active', 'returned', 'overdue'])
                ->nullable()
                ->default('active');
            $table->enum('id_document_type', ['cc', 'passport'])->nullable();
            $table->string('id_document_number', 50)->nullable();
            $table->text('pickup_notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rentals');
    }
};
