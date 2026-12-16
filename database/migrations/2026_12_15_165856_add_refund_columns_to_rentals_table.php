<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rentals', function (Blueprint $table) {
            $table->unsignedBigInteger('refunded_amount')->default(0)->after('paid_total');
            $table->unsignedBigInteger('forfeited_amount')->default(0)->after('refunded_amount');
        });
    }

    public function down(): void
    {
        Schema::table('rentals', function (Blueprint $table) {
            $table->dropColumn(['refunded_amount', 'forfeited_amount']);
        });
    }
};
