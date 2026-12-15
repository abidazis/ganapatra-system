<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var array<string, mixed>
     */
    private array $newDefaults = [
        'rental.max_days' => 14,
        'rental.default_lead_days' => 4,
        'rental.default_return_days' => 2,
        'rental.pricing_mode' => 'per_package',
    ];

    public function up(): void
    {
        $now = now();

        if (DB::table('settings')->where('key', 'rental.buffer_days')->exists()) {
            DB::table('settings')
                ->where('key', 'rental.buffer_days')
                ->update([
                    'value' => json_encode(0),
                    'updated_at' => $now,
                ]);
        }

        foreach ($this->newDefaults as $key => $value) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => json_encode($value),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (DB::table('settings')->where('key', 'rental.buffer_days')->exists()) {
            DB::table('settings')
                ->where('key', 'rental.buffer_days')
                ->update([
                    'value' => json_encode(1),
                    'updated_at' => now(),
                ]);
        }

        DB::table('settings')->whereIn('key', array_keys($this->newDefaults))->delete();
    }
};
