<?php

namespace Database\Seeders;

use App\Models\CashAccount;
use Illuminate\Database\Seeder;

class CashAccountSeeder extends Seeder
{
    public function run(): void
    {
        CashAccount::firstOrCreate(
            ['name' => 'Kas Tunai'],
            ['type' => 'cash', 'opening_balance' => 0, 'is_active' => true],
        );

        CashAccount::firstOrCreate(
            ['name' => 'Bank'],
            ['type' => 'bank', 'opening_balance' => 0, 'is_active' => true],
        );
    }
}
