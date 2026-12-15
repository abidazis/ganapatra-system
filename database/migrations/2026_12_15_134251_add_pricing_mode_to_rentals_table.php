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
            $table->string('pricing_mode', 16)->default('per_package')->after('event_end_date');
        });

        $rawSetting = DB::table('settings')->where('key', 'rental.pricing_mode')->value('value');
        $decoded = $rawSetting !== null ? json_decode((string) $rawSetting, true) : null;
        $mode = in_array($decoded, ['per_package', 'per_day'], true) ? $decoded : 'per_package';

        DB::table('rentals')->update(['pricing_mode' => $mode]);
    }

    public function down(): void
    {
        Schema::table('rentals', function (Blueprint $table) {
            $table->dropColumn('pricing_mode');
        });
    }
};
