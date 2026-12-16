<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_seed_creates_roles_permissions_and_master_data(): void
    {
        $this->seed();

        $this->assertDatabaseCount('roles', 5);
        $this->assertDatabaseCount('permissions', 30);
        $this->assertDatabaseCount('finance_categories', 12);
        $this->assertDatabaseCount('cash_accounts', 2);
        $this->assertDatabaseCount('settings', 27);

        $this->assertDatabaseHas('roles', ['name' => 'owner']);
        $this->assertDatabaseHas('roles', ['name' => 'admin_operasional']);
        $this->assertDatabaseHas('roles', ['name' => 'keuangan']);
        $this->assertDatabaseHas('roles', ['name' => 'staf_gudang']);
        $this->assertDatabaseHas('roles', ['name' => 'pengurus']);

        $this->assertDatabaseHas('finance_categories', ['name' => 'Pembayaran V Pengurus', 'type' => 'expense']);
        $this->assertDatabaseHas('finance_categories', ['name' => 'Pendapatan Sewa', 'type' => 'income']);
        $this->assertDatabaseHas('finance_categories', ['name' => 'Deposit Diterima (Titipan)', 'type' => 'income', 'affects_profit' => false]);
        $this->assertDatabaseHas('finance_categories', ['name' => 'Deposit Dikembalikan/Dipakai', 'type' => 'expense', 'affects_profit' => false]);
        $this->assertDatabaseHas('finance_categories', ['name' => 'Pengembalian Pembayaran Sewa', 'type' => 'expense', 'affects_profit' => true, 'allow_manual' => false, 'is_system' => true]);
        $this->assertDatabaseHas('finance_categories', ['name' => 'Pendapatan Sewa', 'type' => 'income', 'allow_manual' => false]);
        $this->assertDatabaseHas('finance_categories', ['name' => 'Operasional', 'type' => 'expense', 'allow_manual' => true]);

        $this->assertTrue(User::factory()->create()->assignRole('staf_gudang')->can('catalog.stock.manage'));
        $this->assertFalse(User::factory()->create()->assignRole('staf_gudang')->can('catalog.manage'));
        $this->assertTrue(User::factory()->create()->assignRole('admin_operasional')->can('catalog.stock.manage'));

        $owner = User::query()->where('email', 'owner@ganapatra.local')->firstOrFail();

        $this->assertTrue($owner->hasRole('owner'));
        $this->assertTrue($owner->is_active);
        $this->assertDatabaseHas('members', ['user_id' => $owner->id]);
    }

    public function test_default_settings_keep_their_native_types(): void
    {
        $this->seed();

        $this->assertSame(30, Setting::get('share.pct_referrer'));
        $this->assertSame(20, Setting::get('share.pct_preparer'));
        $this->assertSame(50, Setting::get('share.pct_kas'));
        $this->assertSame(0, Setting::get('rental.buffer_days'));
        $this->assertSame(14, Setting::get('rental.max_days'));
        $this->assertSame(4, Setting::get('rental.default_lead_days'));
        $this->assertSame(2, Setting::get('rental.default_return_days'));
        $this->assertSame('per_package', Setting::get('rental.pricing_mode'));
        $this->assertSame('kas_umum', Setting::get('share.penalty_policy'));
        $this->assertSame('Ganapatra', Setting::get('company.name'));
    }
}
