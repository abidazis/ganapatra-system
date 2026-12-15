<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('role', 16);
            $table->unsignedSmallInteger('weight')->default(1);
            $table->timestamps();

            $table->unique(['rental_id', 'member_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_members');
    }
};
