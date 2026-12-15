<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('base_amount')->default(0);
            $table->decimal('pct_referrer', 5, 2)->default(30);
            $table->decimal('pct_preparer', 5, 2)->default(20);
            $table->decimal('pct_kas', 5, 2)->default(50);
            $table->unsignedBigInteger('amount_referrer')->default(0);
            $table->unsignedBigInteger('amount_preparer')->default(0);
            $table->unsignedBigInteger('amount_kas')->default(0);
            $table->string('status', 16)->default('estimated')->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_shares');
    }
};
