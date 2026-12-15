<?php

namespace Database\Seeders;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\Member;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('DemoSeeder hanya boleh dijalankan saat APP_ENV=local.');

            return;
        }

        $categories = [
            ['name' => 'Kostum', 'slug' => 'kostum', 'type' => CategoryType::Kostum, 'sort' => 1],
            ['name' => 'Seragam', 'slug' => 'seragam', 'type' => CategoryType::Seragam, 'sort' => 2],
            ['name' => 'Atribut Paskibra', 'slug' => 'atribut-paskibra', 'type' => CategoryType::AtributPaskibra, 'sort' => 3],
        ];

        $categoryIds = [];

        foreach ($categories as $category) {
            $categoryIds[$category['slug']] = Category::updateOrCreate(
                ['slug' => $category['slug']],
                [
                    'name' => $category['name'],
                    'type' => $category['type'],
                    'sort' => $category['sort'],
                    'is_active' => true,
                ],
            )->id;
        }

        $this->seedMembers();

        $products = [
            ['kostum', 'Kostum Paskibra Putih', 'kostum-paskibra-putih', 75000, 250000, 'Kostum paskibra putih lengkap untuk upacara dan lomba.'],
            ['kostum', 'Kostum Paskibra Merah', 'kostum-paskibra-merah', 75000, 250000, 'Kostum paskibra merah dengan aksesori dasar.'],
            ['kostum', 'Kostum Tari Tradisional', 'kostum-tari-tradisional', 100000, 300000, 'Kostum tari tradisional untuk penampilan sekolah.'],
            ['kostum', 'Kostum Drumband', 'kostum-drumband', 125000, 400000, 'Kostum drumband lengkap dengan atribut.'],
            ['seragam', 'Seragam Sekolah Lengkap', 'seragam-sekolah-lengkap', 50000, 150000, 'Seragam sekolah lengkap atasan dan bawahan.'],
            ['seragam', 'Seragam Pramuka', 'seragam-pramuka', 45000, 150000, 'Seragam pramuka penggalang dan penegak.'],
            ['seragam', 'Seragam PDH', 'seragam-pdh', 60000, 200000, 'Seragam PDH untuk kegiatan resmi.'],
            ['seragam', 'Seragam Batik', 'seragam-batik', 55000, 175000, 'Seragam batik motif klasik dan modern.'],
            ['atribut-paskibra', 'Paket Atribut Paskibra', 'paket-atribut-paskibra', 30000, 100000, 'Paket atribut paskibra: tali, lencana, dan pelengkap.'],
            ['atribut-paskibra', 'Topi Paskibra', 'topi-paskibra', 15000, 50000, 'Topi paskibra warna putih dengan emblem.'],
        ];

        foreach ($products as $index => [$categorySlug, $name, $slug, $price, $deposit, $description]) {
            $product = Product::updateOrCreate(
                ['slug' => $slug],
                [
                    'category_id' => $categoryIds[$categorySlug],
                    'name' => $name,
                    'description' => $description,
                    'price_per_day' => $price,
                    'deposit' => $deposit,
                    'late_fee_per_day' => 25000,
                    'is_published' => true,
                ],
            );

            foreach (['S' => 10, 'M' => 8, 'L' => 6] as $size => $stock) {
                ProductVariant::updateOrCreate(
                    ['sku' => 'GNP-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT).'-'.$size],
                    [
                        'product_id' => $product->id,
                        'size' => $size,
                        'color' => 'Standar',
                        'stock_total' => $stock,
                        'is_active' => true,
                    ],
                );
            }
        }

        $this->command?->info('Data demo katalog & pengurus dibuat.');
    }

    private function seedMembers(): void
    {
        $role = Role::findOrCreate('pengurus', 'web');

        $members = [
            ['Andi Pratama', 'andi@ganapatra.local', 'Koordinator Lapangan'],
            ['Budi Santoso', 'budi@ganapatra.local', 'Penyiap Atribut'],
            ['Citra Lestari', 'citra@ganapatra.local', 'Penyiap Atribut'],
            ['Dewi Anggraini', 'dewi@ganapatra.local', 'Administrasi'],
        ];

        foreach ($members as [$name, $email, $position]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => 'password', 'is_active' => true],
            );

            $user->assignRole($role);

            Member::updateOrCreate(
                ['user_id' => $user->id],
                ['name' => $name, 'position' => $position, 'is_active' => true],
            );
        }
    }
}
