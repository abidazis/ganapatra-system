<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    private array $permissions = [
        'dashboard.view',
        'finance.dashboard.view',
        'catalog.view',
        'catalog.manage',
        'catalog.stock.manage',
        'customer.view',
        'customer.manage',
        'rental.view',
        'rental.manage',
        'rental.status.update',
        'rental.schedule.view',
        'return.manage',
        'invoice.view',
        'invoice.manage',
        'payment.manage',
        'transaction.view',
        'transaction.manage',
        'cashaccount.manage',
        'report.view',
        'report.export',
        'share.view.own',
        'share.view.all',
        'share.settings.manage',
        'payout.manage',
        'member.manage',
        'booking_request.manage',
        'user.manage',
        'role.manage',
        'settings.manage',
        'auditlog.view',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $matrix = [
            'owner' => $this->permissions,
            'admin_operasional' => [
                'dashboard.view',
                'rental.schedule.view',
                'catalog.view',
                'catalog.manage',
                'catalog.stock.manage',
                'customer.view',
                'customer.manage',
                'rental.view',
                'rental.manage',
                'rental.status.update',
                'return.manage',
                'invoice.view',
                'booking_request.manage',
                'share.view.own',
            ],
            'keuangan' => [
                'dashboard.view',
                'finance.dashboard.view',
                'rental.schedule.view',
                'rental.view',
                'customer.view',
                'invoice.view',
                'invoice.manage',
                'payment.manage',
                'transaction.view',
                'transaction.manage',
                'cashaccount.manage',
                'report.view',
                'report.export',
                'share.view.own',
                'share.view.all',
                'payout.manage',
            ],
            'staf_gudang' => [
                'dashboard.view',
                'rental.schedule.view',
                'rental.view',
                'rental.status.update',
                'return.manage',
                'catalog.view',
                'catalog.stock.manage',
                'share.view.own',
            ],
            'pengurus' => [
                'dashboard.view',
                'finance.dashboard.view',
                'rental.schedule.view',
                'share.view.own',
            ],
        ];

        foreach ($matrix as $roleName => $permissions) {
            Role::findOrCreate($roleName, 'web')->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
