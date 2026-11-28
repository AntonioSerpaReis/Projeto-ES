<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devolutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')
                ->constrained('users');
            $table->foreignId('rental_id')
                ->constrained('rentals')
                ->cascadeOnDelete()
                ->unique(); // uma devolução por aluguer (hasOne)
            $table->timestamp('returned_at');
            $table->decimal('late_fee', 10, 2)->default(0.00);
            $table->boolean('deposit_returned')->default(true);
            $table->decimal('damage_fee', 10, 2)->nullable();
            $table->decimal('deposit_retained_amount', 10, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devolutions');
    }
};
