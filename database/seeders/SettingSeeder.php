<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * @var array<string, mixed>
     */
    private array $defaults = [
        'rental.buffer_days' => 0,
        'rental.late_fee_policy' => 'per_day_per_qty',
        'rental.dp_min_percent' => 30,
        'rental.max_days' => 14,
        'rental.default_lead_days' => 4,
        'rental.default_return_days' => 2,
        'rental.pricing_mode' => 'per_package',
        'share.pct_referrer' => 30,
        'share.pct_preparer' => 20,
        'share.pct_kas' => 50,
        'share.trigger' => 'completed_and_paid',
        'share.penalty_policy' => 'kas_umum',
        'share.no_referrer_policy' => 'kas_umum',
        'share.no_preparer_policy' => 'kas_umum',
        'invoice.due_days' => 3,
        'finance.allow_negative_balance' => 0,
        'finance.require_proof_expense' => 0,
        'finance.locked_until' => null,
        'share.forfeit_policy' => 'kas_umum',
        'company.name' => 'Ganapatra',
        'company.address' => 'Jl. Contoh No. 1, Yogyakarta',
        'company.phone' => '',
        'company.whatsapp' => '6281234567890',
        'company.email' => '',
        'company.logo_path' => '',
        'company.signature_path' => '',
        'company.bank_accounts' => [],
    ];

    public function run(): void
    {
        foreach ($this->defaults as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
