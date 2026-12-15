<?php

namespace Database\Seeders;

use App\Models\FinanceCategory;
use Illuminate\Database\Seeder;

class FinanceCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Pendapatan Sewa', 'type' => 'income', 'affects_profit' => true],
            ['name' => 'Denda', 'type' => 'income', 'affects_profit' => true],
            ['name' => 'Lain-lain', 'type' => 'income', 'affects_profit' => true],
            ['name' => 'Deposit Diterima (Titipan)', 'type' => 'income', 'affects_profit' => false],
            ['name' => 'Pembayaran V Pengurus', 'type' => 'expense', 'affects_profit' => true],
            ['name' => 'Maintenance & Perawatan', 'type' => 'expense', 'affects_profit' => true],
            ['name' => 'Pembelian Atribut', 'type' => 'expense', 'affects_profit' => true],
            ['name' => 'Operasional', 'type' => 'expense', 'affects_profit' => true],
            ['name' => 'Pengembalian Deposit', 'type' => 'expense', 'affects_profit' => true],
            ['name' => 'Deposit Dikembalikan/Dipakai', 'type' => 'expense', 'affects_profit' => false],
            ['name' => 'Lain-lain', 'type' => 'expense', 'affects_profit' => true],
        ];

        foreach ($categories as $category) {
            FinanceCategory::query()->updateOrCreate(
                ['name' => $category['name'], 'type' => $category['type']],
                ['is_system' => true, 'affects_profit' => $category['affects_profit']],
            );
        }
    }
}
