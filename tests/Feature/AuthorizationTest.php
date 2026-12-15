<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        Route::middleware(['web', 'auth', 'permission:catalog.manage'])
            ->get('/_test/catalog', fn () => 'ok');
    }

    public function test_pengurus_can_open_dashboard_but_cannot_manage_catalog(): void
    {
        $pengurus = User::factory()->create();
        $pengurus->assignRole('pengurus');

        $this->actingAs($pengurus)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($pengurus)->get('/_test/catalog')->assertForbidden();
    }

    public function test_owner_can_manage_catalog(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->actingAs($owner)->get('/_test/catalog')->assertOk();
    }

    public function test_keuangan_role_has_finance_permissions(): void
    {
        $keuangan = User::factory()->create();
        $keuangan->assignRole('keuangan');

        $this->assertTrue($keuangan->can('finance.dashboard.view'));
        $this->assertTrue($keuangan->can('transaction.manage'));
        $this->assertTrue($keuangan->can('payout.manage'));
        $this->assertTrue($keuangan->can('rental.schedule.view'));
        $this->assertTrue($keuangan->can('rental.view'));
        $this->assertFalse($keuangan->can('catalog.manage'));
        $this->assertFalse($keuangan->can('catalog.stock.manage'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }
}
