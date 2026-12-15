<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            OwnerUserSeeder::class,
            FinanceCategorySeeder::class,
            CashAccountSeeder::class,
            SettingSeeder::class,
        ]);

        // DemoSeeder sengaja TIDAK dipanggil otomatis.
        // Jalankan manual: php artisan db:seed --class=DemoSeeder (APP_ENV=local).
    }
}
