<?php

namespace Database\Seeders;

use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class OwnerUserSeeder extends Seeder
{
    public function run(): void
    {
        Role::findOrCreate('owner', 'web');

        $email = config('ganapatra.owner.email');
        $password = config('ganapatra.owner.password');

        if ($password === 'GantiSaya#2026') {
            $this->command?->warn('OWNER_PASSWORD masih memakai nilai default. WAJIB diganti setelah login.');
        }

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Owner Ganapatra',
                'password' => $password,
                'is_active' => true,
            ],
        );

        $user->assignRole('owner');

        Member::firstOrCreate(
            ['user_id' => $user->id],
            [
                'name' => $user->name,
                'position' => 'Owner',
                'is_active' => true,
            ],
        );

        $this->command?->warn("Akun owner: {$email}. Ganti password default segera setelah login.");
    }
}
