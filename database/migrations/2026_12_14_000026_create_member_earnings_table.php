<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_share_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rental_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('role', 16);
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('status', 16)->default('estimated')->index();
            $table->foreignId('payout_id')->nullable()->constrained('member_payouts')->nullOnDelete();
            $table->timestamps();

            $table->index(['member_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_earnings');
    }
};
