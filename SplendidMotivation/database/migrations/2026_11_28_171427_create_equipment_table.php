<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')
                ->constrained('categories')
                ->restrictOnDelete(); // categoria com equipamentos → 409
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('image_url')->nullable();
            $table->text('description')->nullable();
            $table->decimal('daily_rate', 10, 2);
            $table->unsignedInteger('stock_total')->default(1);
            $table->decimal('security_deposit', 10, 2)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->string('reference', 50)->nullable()->unique();
            $table->string('dimensions', 100)->nullable();
            $table->decimal('weight', 8, 2)->nullable();
            $table->json('specs')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment');
    }
};
