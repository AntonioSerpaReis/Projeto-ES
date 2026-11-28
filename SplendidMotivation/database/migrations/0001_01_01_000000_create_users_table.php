<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('auth0_id')->nullable()->unique();
            $table->string('name');
            $table->string('email')->unique();
            // Temporário: o login do Breeze ainda usa password. Sai na Fase 1 (Auth0).
            $table->string('password')->nullable();
            $table->enum('role', ['admin', 'staff', 'user'])->default('user');
            $table->string('nif', 20)->nullable()->unique();
            $table->text('address')->nullable();
            $table->string('phone', 20)->nullable()->unique();
            $table->string('avatar_url')->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('city')->nullable();
            $table->string('country')->nullable();
            $table->boolean('notify_reservations')->default(true);
            $table->boolean('notify_reminders')->default(true);
            $table->boolean('notify_promotions')->default(false);
            $table->timestamp('terms_accepted_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
