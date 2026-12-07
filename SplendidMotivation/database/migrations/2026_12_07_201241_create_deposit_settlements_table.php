<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acerto da caução depois da devolução (domínio Pagamentos). Primeiro é uma proposta: o cliente vê o
 * detalhe e pode contestar no prazo; danos acima do limite passam antes pelo Admin. Só depois a
 * caução é capturada (no máximo o valor cativado). O que passar a caução fica em dívida.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposit_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservations_id')->unique()->constrained('reservations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('devolution_id')->nullable();
            $table->enum('status', ['review', 'proposed', 'disputed', 'settled']);
            $table->string('payment_method', 20)->nullable();
            $table->decimal('deposit', 10, 2)->default(0);
            $table->decimal('proposed_late_fee', 10, 2)->default(0);
            $table->decimal('proposed_damage_fee', 10, 2)->default(0);
            $table->decimal('late_fee', 10, 2)->default(0);
            $table->decimal('damage_fee', 10, 2)->default(0);
            $table->timestamp('contest_deadline')->nullable();
            $table->text('dispute_reason')->nullable();
            $table->timestamp('disputed_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->decimal('charged', 10, 2)->default(0);
            $table->decimal('returned', 10, 2)->default(0);
            $table->decimal('outstanding', 10, 2)->default(0);
            $table->timestamp('outstanding_paid_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'contest_deadline']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deposit_settlements');
    }
};
