<?php

namespace Database\Seeders;

use App\Models\FinanceCategory;
use Illuminate\Database\Seeder;

class FinanceCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Pendapatan Sewa', 'type' => 'income', 'affects_profit' => true, 'allow_manual' => false],
            ['name' => 'Denda', 'type' => 'income', 'affects_profit' => true, 'allow_manual' => true],
            ['name' => 'Lain-lain', 'type' => 'income', 'affects_profit' => true, 'allow_manual' => true],
            ['name' => 'Deposit Diterima (Titipan)', 'type' => 'income', 'affects_profit' => false, 'allow_manual' => false],
            ['name' => 'Pembayaran V Pengurus', 'type' => 'expense', 'affects_profit' => true, 'allow_manual' => false],
            ['name' => 'Pengembalian Pembayaran Sewa', 'type' => 'expense', 'affects_profit' => true, 'allow_manual' => false],
            ['name' => 'Maintenance & Perawatan', 'type' => 'expense', 'affects_profit' => true, 'allow_manual' => true],
            ['name' => 'Pembelian Atribut', 'type' => 'expense', 'affects_profit' => true, 'allow_manual' => true],
            ['name' => 'Operasional', 'type' => 'expense', 'affects_profit' => true, 'allow_manual' => true],
            ['name' => 'Pengembalian Deposit', 'type' => 'expense', 'affects_profit' => true, 'allow_manual' => true],
            ['name' => 'Deposit Dikembalikan/Dipakai', 'type' => 'expense', 'affects_profit' => false, 'allow_manual' => false],
            ['name' => 'Lain-lain', 'type' => 'expense', 'affects_profit' => true, 'allow_manual' => true],
        ];

        foreach ($categories as $category) {
            FinanceCategory::query()->updateOrCreate(
                ['name' => $category['name'], 'type' => $category['type']],
                [
                    'is_system' => true,
                    'affects_profit' => $category['affects_profit'],
                    'allow_manual' => $category['allow_manual'],
                ],
            );
        }
    }
}
