<?php

namespace Database\Seeders;

use App\Models\FinanceCategory;
use Illuminate\Database\Seeder;

class FinanceCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Pendapatan Sewa', 'type' => 'income'],
            ['name' => 'Denda', 'type' => 'income'],
            ['name' => 'Lain-lain', 'type' => 'income'],
            ['name' => 'Pembayaran V Pengurus', 'type' => 'expense'],
            ['name' => 'Maintenance & Perawatan', 'type' => 'expense'],
            ['name' => 'Pembelian Atribut', 'type' => 'expense'],
            ['name' => 'Operasional', 'type' => 'expense'],
            ['name' => 'Pengembalian Deposit', 'type' => 'expense'],
            ['name' => 'Lain-lain', 'type' => 'expense'],
        ];

        foreach ($categories as $category) {
            FinanceCategory::firstOrCreate(
                ['name' => $category['name'], 'type' => $category['type']],
                ['is_system' => true],
            );
        }
    }
}
