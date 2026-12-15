<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposit_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained()->restrictOnDelete();
            $table->string('type', 16)->index();
            $table->unsignedBigInteger('amount');
            $table->string('method', 32)->nullable();
            $table->foreignId('cash_account_id')->constrained()->restrictOnDelete();
            $table->dateTime('moved_at');
            $table->string('proof_path')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['rental_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deposit_movements');
    }
};
