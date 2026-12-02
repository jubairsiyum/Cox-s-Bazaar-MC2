<?php

namespace App\Helpers;

class MenuHelper
{
    /**
     * Get the main navigation items for the application.
     */
    public static function getMainNavItems(): array
    {
        return [
            [
                'icon' => 'dashboard',
                'name' => 'Dashboard',
                'path' => '/dashboard',
            ],
            [
                'icon' => 'bell',
                'name' => 'Notifications',
                'path' => '/notifications',
                'can' => 'dashboard.view',
            ],
            [
                'icon' => 'box',
                'name' => 'Master Data',
                'canany' => [
                    'brands.view', 'brands.manage', 'categories.view', 'categories.manage',
                    'units.view', 'units.manage', 'products.view', 'products.manage',
                ],
                'subItems' => [
                    ['name' => 'Brands', 'path' => '/brands', 'canany' => ['brands.view', 'brands.manage']],
                    ['name' => 'Categories', 'path' => '/categories', 'canany' => ['categories.view', 'categories.manage']],
                    ['name' => 'Units', 'path' => '/units', 'canany' => ['units.view', 'units.manage']],
                    ['name' => 'Products', 'path' => '/products', 'canany' => ['products.view', 'products.manage']],
                ],
            ],
            [
                'icon' => 'users',
                'name' => 'Parties',
                'canany' => ['customers.view', 'customers.manage', 'suppliers.view', 'suppliers.manage'],
                'subItems' => [
                    [
                        'name' => 'Customers',
                        'canany' => ['customers.view', 'customers.manage'],
                        'subItems' => [
                            ['name' => 'New Customer', 'path' => '/customers/create', 'can' => 'customers.manage'],
                            ['name' => 'Customers List', 'path' => '/customers', 'can' => 'customers.view'],
                            ['name' => 'Import Customers', 'path' => '/customers/import', 'can' => 'customers.manage'],
                        ],
                    ],
                    [
                        'name' => 'Retailers',
                        'can' => 'customers.view',
                        'subItems' => [
                            ['name' => 'New Retailer', 'path' => '/retailers/create', 'can' => 'customers.manage'],
                            ['name' => 'Retailer Directory', 'path' => '/retailers', 'can' => 'customers.view'],
                        ],
                    ],
                    [
                        'name' => 'Suppliers',
                        'canany' => ['suppliers.view', 'suppliers.manage'],
                        'subItems' => [
                            ['name' => 'New Supplier', 'path' => '/suppliers/create', 'can' => 'suppliers.manage'],
                            ['name' => 'Suppliers List', 'path' => '/suppliers', 'can' => 'suppliers.view'],
                            ['name' => 'Import Suppliers', 'path' => '/suppliers/import', 'can' => 'suppliers.manage'],
                        ],
                    ],
                ],
            ],
            [
                'icon' => 'tables',
                'name' => 'Inventory',
                'canany' => ['branches.manage', 'inventory.view', 'stock-adjustments.manage', 'stock-transfers.manage', 'stock-transfers.approve', 'products.view', 'products.manage'],
                'subItems' => [
                    ['name' => 'Branches', 'path' => '/branches', 'can' => 'branches.manage'],
                    ['name' => 'Stocks', 'path' => '/stocks', 'can' => 'inventory.view'],
                    ['name' => 'Requests', 'path' => '/requests', 'canany' => ['products.view', 'products.manage', 'stock-transfers.manage', 'stock-transfers.approve']],
                    ['name' => 'Adjustments', 'path' => '/stock-adjustments', 'can' => 'stock-adjustments.manage'],
                    ['name' => 'Transfers', 'path' => '/stock-transfers', 'can' => 'stock-transfers.manage'],
                ],
            ],
            [
                'icon' => 'forms',
                'name' => 'Purchasing',
                'canany' => ['purchase-orders.manage', 'purchase-invoices.view', 'purchase-invoices.manage', 'purchase-invoices.post', 'supplier-dues.view', 'supplier-dues.manage', 'purchase-returns.manage'],
                'subItems' => [
                    ['name' => 'Purchase Orders', 'path' => '/purchase-orders', 'can' => 'purchase-orders.manage'],
                    ['name' => 'Purchase Invoices', 'path' => '/purchase-invoices', 'canany' => ['purchase-invoices.view', 'purchase-invoices.manage', 'purchase-invoices.post']],
                    ['name' => 'Supplier Due', 'path' => '/supplier-dues', 'canany' => ['supplier-dues.view', 'supplier-dues.manage']],
                    ['name' => 'Purchase Returns', 'path' => '/purchase-returns', 'can' => 'purchase-returns.manage'],
                ],
            ],
            [
                'icon' => 'ecommerce',
                'name' => 'Sales',
                'canany' => ['sales-orders.manage', 'sales-invoices.view', 'sales-invoices.manage', 'sales-invoices.post', 'sales-returns.manage', 'customer-collections.manage'],
                'subItems' => [
                    ['name' => 'Sales Orders', 'path' => '/sales-orders', 'can' => 'sales-orders.manage'],
                    ['name' => 'Sales Invoices', 'path' => '/sales-invoices', 'canany' => ['sales-invoices.view', 'sales-invoices.manage', 'sales-invoices.post']],
                    ['name' => 'Sales Returns', 'path' => '/sales-returns', 'can' => 'sales-returns.manage'],
                    ['name' => 'Collections', 'path' => '/collections', 'canany' => ['sales-invoices.view', 'sales-invoices.manage', 'customer-collections.manage']],
                    ['name' => 'Monthly Targets', 'path' => '/branch-targets', 'canany' => ['sales-invoices.view', 'finance.view']],
                ],
            ],
            [
                'icon' => 'users',
                'name' => 'Field Sales Operations',
                'canany' => ['dsr.view', 'dsr.manage', 'dsr-stock.manage', 'dsr-sales.manage', 'dsr-settlements.manage', 'dsr-deposits.submit'],
                'subItems' => [
                    ['name' => 'DSR Operations', 'path' => '/dsrs', 'canany' => ['dsr.view', 'dsr.manage']],
                    ['name' => 'Settlement Approvals', 'path' => '/dsr-settlements', 'can' => 'dsr-settlements.manage'],
                    ['name' => 'Deposit Approvals', 'path' => '/dsr-deposits', 'can' => 'dsr-settlements.manage'],
                    ['name' => 'Stock Return Approvals', 'path' => '/dsr-stock-returns', 'can' => 'dsr-stock.manage'],
                ],
            ],
            [
                'icon' => 'layout',
                'name' => 'POS Terminal',
                'path' => '/pos',
                'can' => 'pos.access',
            ],
            [
                'icon' => 'charts',
                'name' => 'Finance',
                'canany' => [
                    'finance.view', 'finance.manage',
                    'cash-accounts.manage', 'bank-accounts.manage',
                    'income-transactions.manage', 'expense-transactions.manage',
                    'account-transfers.manage', 'supplier-payments.view', 'supplier-payments.manage',
                ],
                'subItems' => [
                    ['name' => 'Cash Accounts', 'path' => '/cash-accounts', 'canany' => ['finance.view', 'finance.manage', 'cash-accounts.manage']],
                    ['name' => 'Bank Accounts', 'path' => '/bank-accounts', 'canany' => ['finance.view', 'finance.manage', 'bank-accounts.manage']],
                    ['name' => 'Transaction', 'path' => '/transactions', 'canany' => ['finance.view', 'finance.manage', 'income-transactions.manage', 'expense-transactions.manage']],
                    ['name' => 'Transaction Category', 'path' => '/transaction-categories', 'canany' => ['finance.view', 'finance.manage', 'income-transactions.manage', 'expense-transactions.manage']],
                    ['name' => 'Method', 'path' => '/payment-methods', 'canany' => ['finance.view', 'finance.manage', 'income-transactions.manage', 'expense-transactions.manage']],
                    ['name' => 'Transfer', 'path' => '/account-transfers', 'canany' => ['finance.view', 'finance.manage', 'account-transfers.manage']],
                    ['name' => 'Daily Cash Close', 'path' => '/day-closings', 'canany' => ['finance.view', 'finance.manage', 'account-transfers.manage']],
                    ['name' => 'Supplier Payment', 'path' => '/supplier-payments', 'canany' => ['finance.view', 'finance.manage', 'supplier-payments.view', 'supplier-payments.manage']],
                ],
            ],
            [
                'icon' => 'charts',
                'name' => 'Reports',
                'canany' => ['reports.view', 'reports.export', 'dsr.view'],
                'subItems' => [
                    ['name' => 'Sales Report', 'path' => '/reports/sales', 'canany' => ['reports.view', 'reports.export']],
                    ['name' => 'Field Operations Report', 'path' => '/field-reports', 'canany' => ['reports.view', 'dsr.view']],
                ],
            ],
            [
                'icon' => 'authentication',
                'name' => 'Administration',
                'canany' => ['users.view', 'users.create', 'dsr.manage', 'roles.view', 'audit-logs.view', 'settings.manage'],
                'subItems' => [
                    ['name' => 'Users', 'path' => '/users', 'can' => 'users.view'],
                    ['name' => 'Create SR / DSR User', 'path' => '/users/create', 'canany' => ['users.create', 'dsr.manage']],
                    ['name' => 'Roles & Permissions', 'path' => '/roles', 'can' => 'roles.view'],
                    ['name' => 'Audit Logs', 'path' => '/audit-logs', 'can' => 'audit-logs.view'],
                    ['name' => 'Settings', 'path' => '/settings', 'can' => 'settings.manage'],
                ],
            ],
        ];
    }

    /**
     * Focused navigation for field representatives. The portal intentionally
     * exposes only the tools needed during a retailer visit.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getFieldRepresentativeNavItems(?string $workspacePath = null, ?string $settlementPath = null, array $operationPaths = []): array
    {
        $workspacePath ??= '/dsrs';

        return [
            [
                'icon' => 'dashboard',
                'name' => 'Dashboard',
                'path' => '/dsrs',
                'canany' => ['dsr.view', 'dsr-sales.manage'],
            ],
            [
                'icon' => 'ecommerce',
                'name' => 'Field Operations',
                'canany' => ['dsr.view', 'dsr-sales.manage', 'dsr-stock.manage', 'dsr-settlements.manage', 'dsr-deposits.submit'],
                'subItems' => array_values(array_filter([
                    ['name' => 'My Workspace', 'path' => $workspacePath, 'can' => 'dsr.view'],
                    ['name' => 'Record Sale', 'path' => $operationPaths['sales'] ?? $workspacePath, 'can' => 'dsr-sales.manage'],
                    ['name' => 'Record Collection', 'path' => $operationPaths['collections'] ?? $workspacePath, 'can' => 'dsr-sales.manage'],
                    ['name' => 'New Retailer', 'path' => $operationPaths['retailer'] ?? $workspacePath, 'can' => 'dsr-sales.manage'],
                    ['name' => 'Hand Stock', 'path' => $operationPaths['stock'] ?? $workspacePath, 'can' => 'inventory.view'],
                    ['name' => 'Stock Return Approvals', 'path' => '/dsr-stock-returns', 'can' => 'dsr-stock.manage'],
                    ['name' => 'Cash Deposit', 'path' => $operationPaths['deposit'] ?? $workspacePath, 'can' => 'dsr-deposits.submit'],
                    $settlementPath === null ? null : ['name' => 'Settlement', 'path' => $settlementPath, 'can' => 'dsr.view'],
                    ['name' => 'Field Reports', 'path' => '/field-reports', 'can' => 'dsr.view'],
                ])),
            ],
            [
                'icon' => 'users',
                'name' => 'Parties',
                'canany' => ['customers.view', 'customers.manage'],
                'subItems' => [
                    [
                        'name' => 'Customers',
                        'canany' => ['customers.view', 'customers.manage'],
                        'subItems' => [
                            ['name' => 'Customers List', 'path' => '/customers', 'can' => 'customers.view'],
                        ],
                    ],
                ],
            ],
            [
                'icon' => 'box',
                'name' => 'Inventory',
                'canany' => ['products.view', 'inventory.view'],
                'subItems' => [
                    ['name' => 'Products', 'path' => '/products', 'can' => 'products.view'],
                    ['name' => 'Stocks', 'path' => '/stocks', 'can' => 'inventory.view'],
                    ['name' => 'Requests', 'path' => '/requests', 'can' => 'products.view'],
                ],
            ],
            [
                'icon' => 'authentication',
                'name' => 'Administration',
                'can' => 'dashboard.view',
                'subItems' => [
                    [
                        'name' => 'Notifications',
                        'path' => '/notifications',
                        'can' => 'dashboard.view',
                        'badge' => null,
                    ],
                ],
            ],
        ];
    }

    /**
     * Get all menu groups for the sidebar.
     */
    public static function getMenuGroups(): array
    {
        $groups = [
            [
                'title' => 'Menu',
                'items' => self::getMainNavItems(),
            ],
        ];

        return $groups;
    }

    public static function isActive(string $path): bool
    {
        $trimmed = ltrim($path, '/');

        // Route supplier edit page to the "New Supplier" (Add/Update Suppliers) menu item
        if ($trimmed === 'suppliers/create' && request()->routeIs('suppliers.edit')) {
            return true;
        }

        if ($trimmed === 'suppliers' && request()->routeIs('suppliers.edit')) {
            return false;
        }

        // Route customer edit page to the "New Customer" (Add/Update Customers) menu item
        if ($trimmed === 'customers/create' && request()->routeIs('customers.edit')) {
            return true;
        }

        if ($trimmed === 'customers' && request()->routeIs('customers.edit')) {
            return false;
        }

        // Route all product/stock request pages to the "Requests" Inventory nav item
        if ($trimmed === 'requests') {
            return request()->is('requests')
                || request()->is('requests/*')
                || request()->is('products/requests')
                || request()->is('products/requests/*')
                || request()->is('stock-transfers/requests')
                || request()->is('stock-transfers/requests/*');
        }

        if ($trimmed === 'products' && (request()->is('products/requests') || request()->is('products/requests/*'))) {
            return false;
        }

        if ($trimmed === 'stock-transfers' && (request()->is('stock-transfers/requests') || request()->is('stock-transfers/requests/*'))) {
            return false;
        }

        return request()->is($trimmed) || request()->is($trimmed.'/*');
    }

    /**
     * Render SVG icons for the sidebar items.
     */
    public static function getIconSvg(string $iconName): string
    {
        $icons = [
            'dashboard' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M5.5 3.25C4.25736 3.25 3.25 4.25736 3.25 5.5V8.99998C3.25 10.2426 4.25736 11.25 5.5 11.25H9C10.2426 11.25 11.25 10.2426 11.25 8.99998V5.5C11.25 4.25736 10.2426 3.25 9 3.25H5.5ZM4.75 5.5C4.75 5.08579 5.08579 4.75 5.5 4.75H9C9.41421 4.75 9.75 5.08579 9.75 5.5V8.99998C9.75 9.41419 9.41421 9.74998 9 9.74998H5.5C5.08579 9.74998 4.75 9.41419 4.75 8.99998V5.5ZM5.5 12.75C4.25736 12.75 3.25 13.7574 3.25 15V18.5C3.25 19.7426 4.25736 20.75 5.5 20.75H9C10.2426 20.75 11.25 19.7427 11.25 18.5V15C11.25 13.7574 10.2426 12.75 9 12.75H5.5ZM4.75 15C4.75 14.5858 5.08579 14.25 5.5 14.25H9C9.41421 14.25 9.75 14.5858 9.75 15V18.5C9.75 18.9142 9.41421 19.25 9 19.25H5.5C5.08579 19.25 4.75 18.9142 4.75 18.5V15ZM12.75 5.5C12.75 4.25736 13.7574 3.25 15 3.25H18.5C19.7426 3.25 20.75 4.25736 20.75 5.5V8.99998C20.75 10.2426 19.7426 11.25 18.5 11.25H15C13.7574 11.25 12.75 10.2426 12.75 8.99998V5.5ZM15 4.75C14.5858 4.75 14.25 5.08579 14.25 5.5V8.99998C14.25 9.41419 14.5858 9.74998 15 9.74998H18.5C18.9142 9.74998 19.25 9.41419 19.25 8.99998V5.5C19.25 5.08579 18.9142 4.75 18.5 4.75H15ZM15 12.75C13.7574 12.75 12.75 13.7574 12.75 15V18.5C12.75 19.7426 13.7574 20.75 15 20.75H18.5C19.7426 20.75 20.75 19.7427 20.75 18.5V15C20.75 13.7574 19.7426 12.75 18.5 12.75H15ZM14.25 15C14.25 14.5858 14.5858 14.25 15 14.25H18.5C18.9142 14.25 19.25 14.5858 19.25 15V18.5C19.25 18.9142 18.9142 19.25 18.5 19.25H15C14.5858 19.25 14.25 18.9142 14.25 18.5V15Z" fill="currentColor"></path></svg>',

            'box' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>',

            'users' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>',
            'bell' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>',

            'ecommerce' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M2.31641 4H3.49696C4.24468 4 4.87822 4.55068 4.98234 5.29112L5.13429 6.37161M5.13429 6.37161L6.23641 14.2089C6.34053 14.9493 6.97407 15.5 7.72179 15.5L17.0833 15.5C17.6803 15.5 18.2205 15.146 18.4587 14.5986L21.126 8.47023C21.5572 7.4795 20.8312 6.37161 19.7507 6.37161H5.13429Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path><path d="M7.7832 19.5H7.7932M16.3203 19.5H16.3303" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"></path></svg>',

            'calendar' => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"><path fill-rule="evenodd" clip-rule="evenodd" d="M8 2C8.41421 2 8.75 2.33579 8.75 2.75V3.75H15.25V2.75C15.25 2.33579 15.5858 2 16 2C16.4142 2 16.75 2.33579 16.75 2.75V3.75H18.5C19.7426 3.75 20.75 4.75736 20.75 6V9V19C20.75 20.2426 19.7426 21.25 18.5 21.25H5.5C4.25736 21.25 3.25 20.2426 3.25 19V9V6C3.25 4.75736 4.25736 3.75 5.5 3.75H7.25V2.75C7.25 2.33579 7.58579 2 8 2ZM8 5.25H5.5C5.08579 5.25 4.75 5.58579 4.75 6V8.25H19.25V6C19.25 5.58579 18.9142 5.25 18.5 5.25H16H8ZM19.25 9.75H4.75V19C4.75 19.4142 5.08579 19.75 5.5 19.75H18.5C18.9142 19.75 19.25 19.4142 19.25 19V9.75Z" fill="currentColor"></path></svg>',

            'user-profile' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M12 3.5C7.30558 3.5 3.5 7.30558 3.5 12C3.5 14.1526 4.3002 16.1184 5.61936 17.616C6.17279 15.3096 8.24852 13.5955 10.7246 13.5955H13.2746C15.7509 13.5955 17.8268 15.31 18.38 17.6167C19.6996 16.119 20.5 14.153 20.5 12C20.5 7.30558 16.6944 3.5 12 3.5ZM17.0246 18.8566V18.8455C17.0246 16.7744 15.3457 15.0955 13.2746 15.0955H10.7246C8.65354 15.0955 6.97461 16.7744 6.97461 18.8455V18.856C8.38223 19.8895 10.1198 20.5 12 20.5C13.8798 20.5 15.6171 19.8898 17.0246 18.8566ZM2 12C2 6.47715 6.47715 2 12 2C17.5228 2 22 6.47715 22 12C22 17.5228 17.5228 22 12 22C6.47715 22 2 17.5228 2 12ZM11.9991 7.25C10.8847 7.25 9.98126 8.15342 9.98126 9.26784C9.98126 10.3823 10.8847 11.2857 11.9991 11.2857C13.1135 11.2857 14.0169 10.3823 14.0169 9.26784C14.0169 8.15342 13.1135 7.25 11.9991 7.25ZM8.48126 9.26784C8.48126 7.32499 10.0563 5.75 11.9991 5.75C13.9419 5.75 15.5169 7.32499 15.5169 9.26784C15.5169 11.2107 13.9419 12.7857 11.9991 12.7857C10.0563 12.7857 8.48126 11.2107 8.48126 9.26784Z" fill="currentColor"></path></svg>',

            'forms' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M5.5 3.25C4.25736 3.25 3.25 4.25736 3.25 5.5V18.5C3.25 19.7426 4.25736 20.75 5.5 20.75H18.5001C19.7427 20.75 20.7501 19.7426 20.7501 18.5V5.5C20.7501 4.25736 19.7427 3.25 18.5001 3.25H5.5ZM4.75 5.5C4.75 5.08579 5.08579 4.75 5.5 4.75H18.5001C18.9143 4.75 19.2501 5.08579 19.2501 5.5V18.5C19.2501 18.9142 18.9143 19.25 18.5001 19.25H5.5C5.08579 19.25 4.75 18.9142 4.75 18.5V5.5ZM6.25005 9.7143C6.25005 9.30008 6.58583 8.9643 7.00005 8.9643L17 8.96429C17.4143 8.96429 17.75 9.30008 17.75 9.71429C17.75 10.1285 17.4143 10.4643 17 10.4643L7.00005 10.4643C6.58583 10.4643 6.25005 10.1285 6.25005 9.7143ZM6.25005 14.2857C6.25005 13.8715 6.58583 13.5357 7.00005 13.5357H17C17.4143 13.5357 17.75 13.8715 17.75 14.2857C17.75 14.6999 17.4143 15.0357 17 15.0357H7.00005C6.58583 15.0357 6.25005 14.6999 6.25005 14.2857Z" fill="currentColor"></path></svg>',

            'tables' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M3.25 5.5C3.25 4.25736 4.25736 3.25 5.5 3.25H18.5C19.7426 3.25 20.75 4.25736 20.75 5.5V18.5C20.75 19.7426 19.7426 20.75 18.5 20.75H5.5C4.25736 20.75 3.25 19.7426 3.25 18.5V5.5ZM5.5 4.75C5.08579 4.75 4.75 5.08579 4.75 5.5V8.58325L19.25 8.58325V5.5C19.25 5.08579 18.9142 4.75 18.5 4.75H5.5ZM19.25 10.0833H15.416V13.9165H19.25V10.0833ZM13.916 10.0833L10.083 10.0833V13.9165L13.916 13.9165V10.0833ZM8.58301 10.0833H4.75V13.9165H8.58301V10.0833ZM4.75 18.5V15.4165H8.58301V19.25H5.5C5.08579 19.25 4.75 18.9142 4.75 18.5ZM10.083 19.25V15.4165L13.916 15.4165V19.25H10.083ZM15.416 19.25V15.4165H19.25V18.5C19.25 18.9142 18.9142 19.25 18.5 19.25H15.416Z" fill="currentColor"></path></svg>',

            'pages' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M8.50391 4.25C8.50391 3.83579 8.83969 3.5 9.25391 3.5H15.2777C15.4766 3.5 15.6674 3.57902 15.8081 3.71967L18.2807 6.19234C18.4214 6.333 18.5004 6.52376 18.5004 6.72268V16.75C18.5004 17.1642 18.1646 17.5 17.7504 17.5H16.248V17.4993H14.748V17.5H9.25391C8.83969 17.5 8.50391 17.1642 8.50391 16.75V4.25ZM14.748 19H9.25391C8.01126 19 7.00391 17.9926 7.00391 16.75V6.49854H6.24805C5.83383 6.49854 5.49805 6.83432 5.49805 7.24854V19.75C5.49805 20.1642 5.83383 20.5 6.24805 20.5H13.998C14.4123 20.5 14.748 20.1642 14.748 19.75L14.748 19ZM7.00391 4.99854V4.25C7.00391 3.00736 8.01127 2 9.25391 2H15.2777C15.8745 2 16.4468 2.23705 16.8687 2.659L19.3414 5.13168C19.7634 5.55364 20.0004 6.12594 20.0004 6.72268V16.75C20.0004 17.9926 18.9931 19 17.7504 19H16.248L16.248 19.75C16.248 20.9926 15.2407 22 13.998 22H6.24805C5.00541 22 3.99805 20.9926 3.99805 19.75V7.24854C3.99805 6.00589 5.00541 4.99854 6.24805 4.99854H7.00391Z" fill="currentColor"></path></svg>',

            'charts' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C11.5858 2 11.25 2.33579 11.25 2.75V12C11.25 12.4142 11.5858 12.75 12 12.75H21.25C21.6642 12.75 22 12.4142 22 12C22 6.47715 17.5228 2 12 2ZM12.75 11.25V3.53263C13.2645 3.57761 13.7659 3.66843 14.25 3.80098V3.80099C15.6929 4.19606 16.9827 4.96184 18.0104 5.98959C19.0382 7.01734 19.8039 8.30707 20.199 9.75C20.3316 10.2341 20.4224 10.7355 20.4674 11.25H12.75ZM2 12C2 7.25083 5.31065 3.27489 9.75 2.25415V3.80099C6.14748 4.78734 3.5 8.0845 3.5 12C3.5 16.6944 7.30558 20.5 12 20.5C15.9155 20.5 19.2127 17.8525 20.199 14.25H21.7459C20.7251 18.6894 16.7492 22 12 22C6.47715 22 2 17.5229 2 12Z" fill="currentColor" /></svg>',

            'ui-elements' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M11.665 3.75618C11.8762 3.65061 12.1247 3.65061 12.3358 3.75618L18.7807 6.97853L12.3358 10.2009C12.1247 10.3064 11.8762 10.3064 11.665 10.2009L5.22014 6.97853L11.665 3.75618ZM4.29297 8.19199V16.0946C4.29297 16.3787 4.45347 16.6384 4.70757 16.7654L11.25 20.0365V11.6512C11.1631 11.6205 11.0777 11.5843 10.9942 11.5425L4.29297 8.19199ZM12.75 20.037L19.2933 16.7654C19.5474 16.6384 19.7079 16.3787 19.7079 16.0946V8.19199L13.0066 11.5425C12.9229 11.5844 12.8372 11.6207 12.75 11.6515V20.037ZM13.0066 2.41453C12.3732 2.09783 11.6277 2.09783 10.9942 2.41453L4.03676 5.89316C3.27449 6.27429 2.79297 7.05339 2.79297 7.90563V16.0946C2.79297 16.9468 3.27448 17.7259 4.03676 18.1071L10.9942 21.5857L11.3296 20.9149L10.9942 21.5857C11.6277 21.9024 12.3732 21.9024 13.0066 21.5857L19.9641 18.1071C20.7264 17.7259 21.2079 16.9468 21.2079 16.0946V7.90563C21.2079 7.05339 20.7264 6.27429 19.9641 5.89316L13.0066 2.41453Z" fill="currentColor"></path></svg>',

            'authentication' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M14 2.75C14 2.33579 14.3358 2 14.75 2C15.1642 2 15.5 2.33579 15.5 2.75V5.73291L17.75 5.73291H19C19.4142 5.73291 19.75 6.0687 19.75 6.48291C19.75 6.89712 19.4142 7.23291 19 7.23291H18.5L18.5 12.2329C18.5 15.5691 15.9866 18.3183 12.75 18.6901V21.25C12.75 21.6642 12.4142 22 12 22C11.5858 22 11.25 21.6642 11.25 21.25V18.6901C8.01342 18.3183 5.5 15.5691 5.5 12.2329L5.5 7.23291H5C4.58579 7.23291 4.25 6.89712 4.25 6.48291C4.25 6.0687 4.58579 5.73291 5 5.73291L6.25 5.73291L8.5 5.73291L8.5 2.75C8.5 2.33579 8.83579 2 9.25 2C9.66421 2 10 2.33579 10 2.75L10 5.73291L14 5.73291V2.75ZM7 7.23291L7 12.2329C7 14.9943 9.23858 17.2329 12 17.2329C14.7614 17.2329 17 14.9943 17 12.2329L17 7.23291L7 7.23291Z" fill="currentColor"></path></svg>',

            'layout' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M9.33301 9.33301V19.9998M20 9.33301H4M5.5 20H18.5C19.3284 20 20 19.3284 20 18.5V5.5C20 4.67157 19.3284 4 18.5 4H5.5C4.67157 4 4 4.67157 4 5.5V18.5C4 19.3284 4.67157 20 5.5 20Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'supplier-details' => '<svg width="18" height="18" viewBox="0 0 576 512" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M64 32C28.7 32 0 60.7 0 96V416c0 35.3 28.7 64 64 64H512c35.3 0 64-28.7 64-64V96c0-35.3-28.7-64-64-64H64zm80 256h64c44.2 0 80 35.8 80 80c0 8.8-7.2 16-16 16H80c-8.8 0-16-7.2-16-16c0-44.2 35.8-80 80-80zm-32-96a64 64 0 1 1 128 0 64 64 0 1 1 -128 0zm256-32H496c8.8 0 16 7.2 16 16s-7.2 16-16 16H368c-8.8 0-16-7.2-16-16s7.2-16 16-16zm0 64H496c8.8 0 16 7.2 16 16s-7.2 16-16 16H368c-8.8 0-16-7.2-16-16s7.2-16 16-16zm0 64H496c8.8 0 16 7.2 16 16s-7.2 16-16 16H368c-8.8 0-16-7.2-16-16s7.2-16 16-16z"/></svg>',
            'supplier-dues' => '<svg width="18" height="18" viewBox="0 0 512 512" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M243.4 2.6l-224 96c-14 6-21.8 21-18.7 35.8S16.8 160 32 160v8c0 13.3 10.7 24 24 24H456c13.3 0 24-10.7 24-24v-8c15.2 0 28.3-10.7 31.3-25.6s-4.8-29.9-18.7-35.8l-224-96c-8-3.4-17.2-3.4-25.2 0zM128 224H64V420.3c-.6 .3-1.2 .7-1.8 1.1l-48 32c-11.7 7.8-17 22.4-12.9 35.9S17.9 512 32 512H480c14.1 0 26.5-9.2 30.6-22.7s-1.1-28.1-12.9-35.9l-48-32c-.6-.4-1.2-.7-1.8-1.1V224H384V416H344V224H280V416H232V224H168V416H128V224zM256 64a32 32 0 1 1 0 64 32 32 0 1 1 0-64z"/></svg>',
            'supplier-orders' => '<svg width="18" height="18" viewBox="0 0 576 512" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M0 24C0 10.7 10.7 0 24 0H69.5c22 0 41.5 12.8 50.6 32h411c26.3 0 45.5 25 38.6 50.4l-41 152.3c-8.5 31.4-37 53.3-69.5 53.3H170.7l5.4 28.5c2.2 11.3 12.1 19.5 23.6 19.5H488c13.3 0 24 10.7 24 24s-10.7 24-24 24H199.7c-34.6 0-64.3-24.6-70.7-58.5L77.4 54.5c-.7-3.8-4-6.5-7.9-6.5H24C10.7 48 0 37.3 0 24zM128 464a48 48 0 1 1 96 0 48 48 0 1 1 -96 0zm336-48a48 48 0 1 1 0 96 48 48 0 1 1 0-96z"/></svg>',
            'supplier-payments' => '<svg width="18" height="18" viewBox="0 0 576 512" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M0 112.5V422.3c0 18 10.1 35 27 41.3c87 32.5 174 10.3 261-11.9c79.8-20.3 159.6-40.7 239.3-18.9c23 6.3 48.7-9.5 48.7-33.4V89.7c0-18-10.1-35-27-41.3C462 15.9 375 38.1 288 60.3C208.2 80.6 128.4 100.9 48.7 79.1C25.6 72.8 0 88.6 0 112.5zM288 352c-44.2 0-80-43-80-96s35.8-96 80-96s80 43 80 96s-35.8 96-80 96zM64 352c35.3 0 64 28.7 64 64H64V352zm64-208c0 35.3-28.7 64-64 64V144h64zM512 304v64H448c0-35.3 28.7-64 64-64zM448 96h64v64c-35.3 0-64-28.7-64-64z"/></svg>',
            'supplier-returns' => '<svg width="18" height="18" viewBox="0 0 512 512" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M48.5 224H40c-13.3 0-24-10.7-24-24V72c0-9.7 5.8-18.5 14.8-22.2s19.3-1.7 26.2 5.2L98.6 96.6c87.6-86.5 228.7-86.2 315.8 1c87.5 87.5 87.5 229.3 0 316.8s-229.3 87.5-316.8 0c-12.5-12.5-12.5-32.8 0-45.3s32.8-12.5 45.3 0c62.5 62.5 163.8 62.5 226.3 0s62.5-163.8 0-226.3c-62.2-62.2-162.7-62.5-225.3-1L185 183c6.9 6.9 8.9 17.2 5.2 26.2s-12.5 14.8-22.2 14.8H48.5z"/></svg>',
            'supplier-requests' => '<svg width="18" height="18" viewBox="0 0 512 512" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M498.1 5.6c10.1 7 15.4 19.1 13.5 31.2l-64 416c-1.5 9.7-7.4 18.2-16 23s-18.9 5.4-28 1.6L284 427.7l-68.5 74.1c-8.9 9.7-22.9 12.9-35.2 8.1S160 493.2 160 480V396.4c0-4 1.5-7.8 4.2-10.7L331.8 202.8c5.8-6.3 5.6-16-.4-22s-15.7-6.4-22-.7L106 360.8 17.7 316.6C7.1 311.3 .3 300.7 0 288.9s5.9-22.8 16.1-28.7l448-256c10.7-6.1 23.9-5.5 34 1.4z"/></svg>',
            'supplier-activity' => '<svg width="18" height="18" viewBox="0 0 512 512" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M75 75L41 41C25.9 25.9 0 36.6 0 57.9V168c0 13.3 10.7 24 24 24H134.1c21.4 0 32.1-25.9 17-41l-30.8-30.8C155 85.5 203 64 256 64c106 0 192 86 192 192s-86 192-192 192c-40.8 0-78.6-12.7-109.7-34.4c-14.5-10.1-34.4-6.6-44.6 7.9s-6.6 34.4 7.9 44.6C151.2 495 201.7 512 256 512c141.4 0 256-114.6 256-256S397.4 0 256 0C185.3 0 121.3 28.7 75 75zm181 53c-13.3 0-24 10.7-24 24V256c0 6.4 2.5 12.5 7 17l72 72c9.4 9.4 24.6 9.4 33.9 0s9.4-24.6 0-33.9l-65-65V152c0-13.3-10.7-24-24-24z"/></svg>',
        ];

        return $icons[$iconName] ?? '<svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" fill="currentColor"/></svg>';
    }
}
