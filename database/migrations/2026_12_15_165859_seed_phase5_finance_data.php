<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var list<array{name: string, type: string, affects_profit: bool, allow_manual: bool}>
     */
    private array $categories = [
        ['name' => 'Pendapatan Sewa', 'type' => 'income', 'affects_profit' => true, 'allow_manual' => false],
        ['name' => 'Pembayaran V Pengurus', 'type' => 'expense', 'affects_profit' => true, 'allow_manual' => false],
        ['name' => 'Deposit Diterima (Titipan)', 'type' => 'income', 'affects_profit' => false, 'allow_manual' => false],
        ['name' => 'Deposit Dikembalikan/Dipakai', 'type' => 'expense', 'affects_profit' => false, 'allow_manual' => false],
        ['name' => 'Pengembalian Pembayaran Sewa', 'type' => 'expense', 'affects_profit' => true, 'allow_manual' => false],
    ];

    /**
     * @var array<string, mixed>
     */
    private array $settings = [
        'finance.allow_negative_balance' => 0,
        'finance.require_proof_expense' => 0,
        'finance.locked_until' => null,
        'share.forfeit_policy' => 'kas_umum',
    ];

    public function up(): void
    {
        $now = now();

        foreach ($this->categories as $category) {
            $exists = DB::table('finance_categories')
                ->where('name', $category['name'])
                ->where('type', $category['type'])
                ->exists();

            if ($exists) {
                DB::table('finance_categories')
                    ->where('name', $category['name'])
                    ->where('type', $category['type'])
                    ->update([
                        'is_system' => true,
                        'affects_profit' => $category['affects_profit'],
                        'allow_manual' => $category['allow_manual'],
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('finance_categories')->insert([
                    'name' => $category['name'],
                    'type' => $category['type'],
                    'is_system' => true,
                    'allow_manual' => $category['allow_manual'],
                    'affects_profit' => $category['affects_profit'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        foreach ($this->settings as $key => $value) {
            $exists = DB::table('settings')->where('key', $key)->exists();

            if (! $exists) {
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
        // Data seed dibiarkan agar rollback sebagian aman.
    }
};
