<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /** @var list<string> */
    private array $permissions = [
        'dashboard.view',
        'customers.view', 'customers.create', 'customers.edit', 'customers.merge', 'customers.archive', 'customers.export',
        'suppliers.view', 'suppliers.create', 'suppliers.edit', 'suppliers.archive', 'suppliers.export',
        'products.view', 'products.create', 'products.edit', 'products.archive', 'products.prices',
        'inventory.view', 'inventory.adjust', 'inventory.transfer', 'inventory.reconcile', 'inventory.export',
        'quotations.view', 'quotations.create', 'quotations.edit', 'quotations.convert', 'quotations.cancel', 'quotations.export',
        'invoices.view', 'invoices.create', 'invoices.edit', 'invoices.confirm', 'invoices.cancel', 'invoices.return', 'invoices.export',
        'purchases.view', 'purchases.create', 'purchases.edit', 'purchases.confirm', 'purchases.cancel', 'purchases.return', 'purchases.export',
        'expenses.view', 'expenses.create', 'expenses.cancel', 'expenses.export',
        'payments.view', 'payments.create', 'payments.edit', 'payments.cancel', 'payments.allocate', 'payments.export',
        'accounting.view', 'accounting.post', 'accounting.vouchers', 'accounting.periods', 'accounting.reopen', 'accounting.settings',
        'reports.view', 'reports.financial', 'reports.export',
        'users.view', 'users.create', 'users.edit', 'users.disable', 'users.sessions',
        'roles.view', 'roles.create', 'roles.edit', 'roles.delete',
        'settings.view', 'settings.edit', 'settings.security',
        'audit.view', 'audit.export',
        'backup.view', 'backup.create', 'backup.download', 'backup.restore', 'backup.delete',
        'security.view', 'security.manage', 'health.view',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ($this->permissions as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $all = Permission::query()->pluck('name')->all();
        $rolePermissions = [
            'Owner' => $all,
            'Administrator' => array_values(array_diff($all, [
                'accounting.reopen', 'settings.security', 'backup.restore', 'backup.delete',
            ])),
            'Accountant' => $this->matching([
                'dashboard.', 'customers.view', 'suppliers.view', 'invoices.view', 'purchases.view',
                'payments.', 'expenses.', 'accounting.', 'reports.', 'audit.view',
            ]),
            'Billing Staff' => $this->matching([
                'dashboard.', 'customers.view', 'customers.create', 'customers.edit',
                'products.view', 'quotations.', 'invoices.', 'payments.view', 'payments.create',
                'payments.allocate', 'reports.view',
            ], ['quotations.cancel', 'invoices.cancel', 'invoices.return', 'payments.cancel']),
            'Inventory Manager' => $this->matching([
                'dashboard.', 'suppliers.', 'products.', 'inventory.', 'purchases.', 'reports.view',
            ], ['purchases.cancel', 'purchases.return']),
            'Viewer' => [
                'dashboard.view', 'customers.view', 'suppliers.view', 'products.view', 'inventory.view',
                'quotations.view', 'invoices.view', 'purchases.view', 'expenses.view', 'payments.view',
                'reports.view',
            ],
        ];

        foreach ($rolePermissions as $name => $permissions) {
            $role = Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @param list<string> $patterns @param list<string> $except @return list<string> */
    private function matching(array $patterns, array $except = []): array
    {
        return array_values(array_filter($this->permissions, function (string $permission) use ($patterns, $except): bool {
            if (in_array($permission, $except, true)) {
                return false;
            }
            foreach ($patterns as $pattern) {
                if ($permission === $pattern || (str_ends_with($pattern, '.') && str_starts_with($permission, $pattern))) {
                    return true;
                }
            }

            return false;
        }));
    }
}
