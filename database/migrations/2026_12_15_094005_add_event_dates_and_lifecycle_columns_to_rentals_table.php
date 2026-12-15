<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rentals', function (Blueprint $table) {
            $table->date('event_start_date')->nullable()->after('start_date');
            $table->date('event_end_date')->nullable()->after('event_start_date');
            $table->timestamp('picked_up_at')->nullable()->after('status');
            $table->foreignId('picked_up_by')->nullable()->after('picked_up_at')->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('paid_total');
            $table->text('cancel_reason')->nullable()->after('cancelled_at');

            $table->index(['event_start_date', 'event_end_date']);
        });

        DB::table('rentals')
            ->whereNull('event_start_date')
            ->update([
                'event_start_date' => DB::raw('start_date'),
                'event_end_date' => DB::raw('end_date'),
            ]);
    }

    public function down(): void
    {
        Schema::table('rentals', function (Blueprint $table) {
            $table->dropIndex(['event_start_date', 'event_end_date']);
            $table->dropConstrainedForeignId('picked_up_by');
            $table->dropColumn([
                'event_start_date',
                'event_end_date',
                'picked_up_at',
                'cancelled_at',
                'cancel_reason',
            ]);
        });
    }
};
