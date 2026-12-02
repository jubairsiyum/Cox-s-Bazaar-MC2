<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // ── Define all permissions ─────────────────────────────────
        $permissions = [
            // Users
            'users.view', 'users.create', 'users.update', 'users.deactivate',
            // Roles
            'roles.view', 'roles.manage',
            // Products
            'brands.manage', 'brands.view', 'categories.manage', 'categories.view', 'units.manage', 'units.view', 'products.manage', 'products.view',
            // Suppliers
            'suppliers.manage', 'suppliers.view',
            // Customers
            'customers.manage', 'customers.view',
            // Branches & Inventory
            'branches.manage', 'inventory.view',
            'stock-adjustments.manage', 'stock-transfers.manage', 'stock-transfers.approve',
            'account-transfers.manage',
            // Purchasing
            'purchase-orders.manage', 'purchase-invoices.manage',
            'purchase-invoices.post', 'purchase-invoices.view', 'purchase-invoices.approve',
            'purchase-returns.manage', 'purchase-returns.approve', 'supplier-payments.manage',
            'supplier-dues.view', 'supplier-dues.manage',
            // Sales
            'sales-orders.manage', 'sales-invoices.manage',
            'sales-invoices.post', 'sales-invoices.view',
            'sales-returns.manage', 'sales-returns.approve', 'customer-collections.manage',
            'dsr.view', 'dsr.manage', 'dsr-stock.manage', 'dsr-sales.manage', 'dsr-settlements.manage', 'dsr-deposits.submit',
            // POS
            'pos.access',
            // Finance
            'finance.manage', 'finance.view',
            'cash-accounts.manage', 'bank-accounts.manage',
            'income-transactions.manage', 'expense-transactions.manage',
            'account-transfers.manage', 'supplier-payments.view',
            // Reports
            'reports.view', 'reports.export',
            // Settings & Audit
            'settings.manage', 'audit-logs.view',
            // Dashboard
            'dashboard.view',
            // Manage users permission
            'manage-users',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // ── Super Admin: has all permissions via Gate bypass ──────
        $superAdmin = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $superAdmin->syncPermissions(Permission::all());

        $dsrRole = Role::firstOrCreate(['name' => 'DSR', 'guard_name' => 'web']);
        $dsrRole->syncPermissions([
            'dashboard.view', 'products.view', 'customers.view', 'inventory.view',
            'dsr.view', 'dsr-sales.manage', 'dsr-deposits.submit',
        ]);

        $srRole = Role::firstOrCreate(['name' => 'SR', 'guard_name' => 'web']);
        $srRole->syncPermissions([
            'dashboard.view', 'products.view', 'customers.view', 'inventory.view',
            'sales-invoices.view', 'sales-invoices.manage', 'sales-invoices.post',
            'customer-collections.manage', 'dsr.view', 'dsr-sales.manage', 'dsr-deposits.submit',
        ]);

        // ── Manager ───────────────────────────────────────────────
        $manager = Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'web']);
        $manager->syncPermissions([
            'dashboard.view',
            'users.view', 'users.create', 'users.update',
            'manage-users',
            'brands.manage', 'brands.view', 'categories.manage', 'categories.view', 'units.manage', 'units.view', 'products.manage', 'products.view',
            'suppliers.manage', 'suppliers.view',
            'customers.manage', 'customers.view',
            'branches.manage', 'inventory.view',
            'stock-adjustments.manage', 'stock-transfers.manage', 'stock-transfers.approve',
            'account-transfers.manage',
            'purchase-orders.manage', 'purchase-invoices.manage',
            'purchase-invoices.post', 'purchase-invoices.view', 'purchase-invoices.approve',
            'purchase-returns.manage', 'purchase-returns.approve', 'supplier-payments.manage',
            'supplier-dues.view', 'supplier-dues.manage',
            'sales-orders.manage', 'sales-invoices.manage',
            'sales-invoices.post', 'sales-invoices.view',
            'sales-returns.manage', 'sales-returns.approve', 'customer-collections.manage',
            'dsr.view', 'dsr-stock.manage', 'dsr-sales.manage', 'dsr-settlements.manage',
            'pos.access',
            'finance.view',
            'reports.view', 'reports.export',
            'audit-logs.view',
        ]);

        // ── Accountant ────────────────────────────────────────────
        $accountant = Role::firstOrCreate(['name' => 'Accountant', 'guard_name' => 'web']);
        $accountant->syncPermissions([
            'dashboard.view',
            'products.view', 'brands.view', 'categories.view', 'units.view', 'suppliers.view', 'customers.view',
            'inventory.view',
            'purchase-invoices.view', 'sales-invoices.view',
            'supplier-payments.view',
            'finance.manage', 'finance.view',
            'cash-accounts.manage', 'bank-accounts.manage',
            'income-transactions.manage', 'expense-transactions.manage',
            'account-transfers.manage',
            'customer-collections.manage', 'supplier-payments.manage', 'dsr.view', 'dsr-settlements.manage',
            'reports.view', 'reports.export',
        ]);

        // ── Sales Staff ───────────────────────────────────────────
        $salesStaff = Role::firstOrCreate(['name' => 'Sales Staff', 'guard_name' => 'web']);
        $salesStaff->syncPermissions([
            'dashboard.view',
            'products.view', 'brands.view', 'categories.view', 'customers.view', 'inventory.view',
            'sales-orders.manage', 'sales-invoices.manage',
            'sales-invoices.post', 'sales-invoices.view',
            'sales-returns.manage',
            'customer-collections.manage',
            'pos.access',
            'reports.view',
        ]);

        // ── Outlet Manager (branch-scoped) ───────────────────────
        $outletManager = Role::firstOrCreate(['name' => 'Outlet Manager', 'guard_name' => 'web']);
        $outletManager->syncPermissions([
            'dashboard.view',
            'products.view',
            'customers.view', 'inventory.view',
            'stock-adjustments.manage', 'stock-transfers.manage', 'stock-transfers.approve',
            'account-transfers.manage',
            'purchase-orders.manage', 'purchase-invoices.manage',
            'purchase-invoices.post', 'purchase-invoices.view', 'purchase-invoices.approve',
            'purchase-returns.manage', 'purchase-returns.approve',
            'sales-orders.manage', 'sales-invoices.view', 'sales-invoices.manage', 'sales-invoices.post',
            'sales-returns.manage', 'sales-returns.approve', 'customer-collections.manage', 'pos.access',
            'supplier-payments.view', 'supplier-payments.manage',
            'supplier-dues.view', 'supplier-dues.manage',
            'finance.view',
            'reports.view', 'reports.export',
        ]);

        // ── Storekeeper ───────────────────────────────────────────
        $storekeeper = Role::firstOrCreate(['name' => 'Storekeeper', 'guard_name' => 'web']);
        $storekeeper->syncPermissions([
            'dashboard.view',
            'products.manage', 'products.view',
            'brands.manage', 'brands.view', 'categories.manage', 'categories.view', 'units.manage', 'units.view',
            'branches.manage', 'inventory.view',
            'stock-adjustments.manage', 'stock-transfers.manage',
            'purchase-invoices.view', 'purchase-invoices.post',
            'purchase-returns.manage',
        ]);

        $this->command?->info('Roles and permissions seeded.');
    }
}
