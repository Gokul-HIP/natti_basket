<?php

namespace App\Support;

use App\Enums\AdminRole;

class PermissionRegistry
{
    /**
     * Centralized permission definitions grouped by operational module.
     *
     * @return list<array{
     *     module: string,
     *     key: string,
     *     permissions: list<array{name: string, label: string, description: string, critical?: bool}>
     * }>
     */
    public static function modules(): array
    {
        return [
            [
                'module' => 'Dashboard',
                'key' => 'dashboard',
                'permissions' => [
                    [
                        'name' => 'dashboard.view',
                        'label' => 'View Admin Dashboard',
                        'description' => 'Access the main operations dashboard overview.',
                    ],
                ],
            ],
            [
                'module' => 'Staff Management',
                'key' => 'staff',
                'permissions' => [
                    [
                        'name' => 'staff.view',
                        'label' => 'View Staff Directory',
                        'description' => 'Browse staff listings and inspect employee profile details.',
                    ],
                    [
                        'name' => 'staff.create',
                        'label' => 'Create Staff Accounts',
                        'description' => 'Onboard new staff accounts and issue activation invitations.',
                    ],
                    [
                        'name' => 'staff.update',
                        'label' => 'Update Staff Profiles',
                        'description' => 'Modify employee profile details, designation, and contact records.',
                    ],
                    [
                        'name' => 'staff.deactivate',
                        'label' => 'Change Account Status',
                        'description' => 'Activate, deactivate, or suspend staff accounts.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'staff.assign-role',
                        'label' => 'Assign Staff Roles',
                        'description' => 'Assign or update operational roles on staff accounts.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'staff.reset-password',
                        'label' => 'Initiate Password Reset',
                        'description' => 'Trigger secure password setup or reset links for staff members.',
                    ],
                ],
            ],
            [
                'module' => 'Roles & Permissions',
                'key' => 'roles',
                'permissions' => [
                    [
                        'name' => 'roles.view',
                        'label' => 'View Roles & Matrix',
                        'description' => 'Inspect operational roles, assigned staff, and permission matrix.',
                    ],
                    [
                        'name' => 'roles.create',
                        'label' => 'Create Custom Roles',
                        'description' => 'Create new custom roles for specialized operational teams.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'roles.update',
                        'label' => 'Edit Role Details',
                        'description' => 'Update role metadata for non-protected roles.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'roles.delete',
                        'label' => 'Delete Custom Roles',
                        'description' => 'Remove unused custom roles.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'roles.assign-permissions',
                        'label' => 'Assign Role Permissions',
                        'description' => 'Grant or revoke granular permissions on roles.',
                        'critical' => true,
                    ],
                ],
            ],
            [
                'module' => 'Audit & Security',
                'key' => 'audit',
                'permissions' => [
                    [
                        'name' => 'audit-logs.view',
                        'label' => 'View Audit Logs',
                        'description' => 'Inspect security and administrative audit trails.',
                    ],
                ],
            ],
            [
                'module' => 'Orders (Upcoming)',
                'key' => 'orders',
                'permissions' => [
                    [
                        'name' => 'orders.view',
                        'label' => 'View Orders',
                        'description' => 'Inspect order queues and details (scoped by role).',
                    ],
                    [
                        'name' => 'orders.create',
                        'label' => 'Create Manual Orders',
                        'description' => 'Enter phone, WhatsApp, or walk-in manual orders.',
                    ],
                    [
                        'name' => 'orders.update',
                        'label' => 'Update Order Fulfillment',
                        'description' => 'Advance packing, confirmation, and fulfillment statuses.',
                    ],
                    [
                        'name' => 'orders.cancel',
                        'label' => 'Cancel Orders',
                        'description' => 'Cancel orders with operational audit reasons.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'orders.assign-delivery',
                        'label' => 'Assign Order Delivery',
                        'description' => 'Assign orders to regional dispatch waves and partners.',
                    ],
                ],
            ],
            [
                'module' => 'Customers',
                'key' => 'customers',
                'permissions' => [
                    [
                        'name' => 'customers.view',
                        'label' => 'View Customers',
                        'description' => 'View customer directory, profile details, and saved addresses.',
                    ],
                    [
                        'name' => 'customers.create',
                        'label' => 'Create Customers',
                        'description' => 'Create customer accounts and onboard patrons from admin.',
                    ],
                    [
                        'name' => 'customers.update',
                        'label' => 'Update Customers',
                        'description' => 'Edit customer profile details and contact information.',
                    ],
                    [
                        'name' => 'customers.activate',
                        'label' => 'Activate Customers',
                        'description' => 'Activate inactive, suspended, or pending customer accounts.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'customers.deactivate',
                        'label' => 'Deactivate Customers',
                        'description' => 'Deactivate customer accounts while preserving history.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'customers.suspend',
                        'label' => 'Suspend Customers',
                        'description' => 'Suspend customer authentication for policy or fraud review.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'customers.manage-addresses',
                        'label' => 'Manage Customer Addresses',
                        'description' => 'Add, edit, deactivate, delete, and set default customer addresses.',
                    ],
                    [
                        'name' => 'customers.view-notes',
                        'label' => 'View Internal Notes',
                        'description' => 'Read staff-only internal customer notes.',
                    ],
                    [
                        'name' => 'customers.create-notes',
                        'label' => 'Create Internal Notes',
                        'description' => 'Add internal operational or support notes to customer profiles.',
                    ],
                    [
                        'name' => 'customers.manage-preferences',
                        'label' => 'Manage Customer Preferences',
                        'description' => 'Update customer communication channels and consent records.',
                    ],
                ],
            ],
            [
                'module' => 'Catalogue & Inventory',
                'key' => 'catalogue',
                'permissions' => [
                    [
                        'name' => 'categories.view',
                        'label' => 'View Categories',
                        'description' => 'View category hierarchy, counts, and category details.',
                    ],
                    [
                        'name' => 'categories.create',
                        'label' => 'Create Categories',
                        'description' => 'Create new product categories and upload category images.',
                    ],
                    [
                        'name' => 'categories.update',
                        'label' => 'Update Categories',
                        'description' => 'Edit category names, hierarchy, and category images.',
                    ],
                    [
                        'name' => 'categories.reorder',
                        'label' => 'Reorder Categories',
                        'description' => 'Adjust category display sequence and priority.',
                    ],
                    [
                        'name' => 'categories.toggle-status',
                        'label' => 'Activate / Deactivate Categories',
                        'description' => 'Toggle category storefront visibility.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'categories.delete',
                        'label' => 'Delete Categories',
                        'description' => 'Delete unused categories with no products or child categories.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'products.view',
                        'label' => 'View Products',
                        'description' => 'View product listings, details, and export CSV.',
                    ],
                    [
                        'name' => 'products.create',
                        'label' => 'Create Products',
                        'description' => 'Add new products, pricing, and product images.',
                    ],
                    [
                        'name' => 'products.update',
                        'label' => 'Update Products',
                        'description' => 'Edit product details, category, pricing, and images.',
                    ],
                    [
                        'name' => 'products.toggle-status',
                        'label' => 'Toggle Product Live Status',
                        'description' => 'Activate or deactivate products on the storefront.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'products.delete',
                        'label' => 'Delete Products',
                        'description' => 'Archive or delete catalogue products.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'inventory.view',
                        'label' => 'View Inventory',
                        'description' => 'View stock levels across stores and hubs.',
                    ],
                    [
                        'name' => 'inventory.adjust',
                        'label' => 'Adjust Stock',
                        'description' => 'Record stock adjustments and shrinkage logs.',
                    ],
                    [
                        'name' => 'inventory.transfer',
                        'label' => 'Request Stock Transfer',
                        'description' => 'Initiate inter-hub inventory transfers.',
                    ],
                    [
                        'name' => 'inventory.approve-transfer',
                        'label' => 'Approve Stock Transfer',
                        'description' => 'Approve pending inventory transfer requests.',
                        'critical' => true,
                    ],
                ],
            ],
            [
                'module' => 'Delivery Operations (Upcoming)',
                'key' => 'deliveries',
                'permissions' => [
                    [
                        'name' => 'deliveries.view',
                        'label' => 'View Deliveries',
                        'description' => 'View scheduled waves and assigned runs.',
                    ],
                    [
                        'name' => 'deliveries.assign',
                        'label' => 'Assign Delivery Partner',
                        'description' => 'Assign delivery partners to dispatch runs.',
                    ],
                    [
                        'name' => 'deliveries.reassign',
                        'label' => 'Request Reassignment',
                        'description' => 'Reassign deliveries when capacity or SLA shifts.',
                    ],
                    [
                        'name' => 'deliveries.approve-reassignment',
                        'label' => 'Approve Reassignment',
                        'description' => 'Approve delivery partner reassignment overrides.',
                        'critical' => true,
                    ],
                ],
            ],
            [
                'module' => 'Service Area Management',
                'key' => 'service-areas',
                'permissions' => [
                    [
                        'name' => 'service-areas.view',
                        'label' => 'View Service Areas',
                        'description' => 'View cities, areas, service-area pincodes, and deactivation impact summaries.',
                    ],
                    [
                        'name' => 'service-areas.create',
                        'label' => 'Create Service Areas',
                        'description' => 'Create cities, areas, and pincode service areas.',
                    ],
                    [
                        'name' => 'service-areas.update',
                        'label' => 'Update Service Areas',
                        'description' => 'Edit city, area, delivery charge, and daily capacity settings.',
                    ],
                    [
                        'name' => 'service-areas.activate',
                        'label' => 'Activate Service Areas',
                        'description' => 'Activate cities, areas, and service-area pincodes.',
                    ],
                    [
                        'name' => 'service-areas.deactivate',
                        'label' => 'Deactivate Service Areas',
                        'description' => 'Deactivate cities, areas, or service areas after reviewing linked-address impact.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'service-areas.test-pincode',
                        'label' => 'Test Pincode Serviceability',
                        'description' => 'Query all matching areas, charges, and capacities for a pincode.',
                    ],
                    [
                        'name' => 'service-areas.link-customer-address',
                        'label' => 'Link Customer Address Service Area',
                        'description' => 'Manually link or relink customer addresses to active service areas.',
                    ],
                ],
            ],
            [
                'module' => 'Finance (Upcoming)',
                'key' => 'finance',
                'permissions' => [
                    [
                        'name' => 'payments.view',
                        'label' => 'View Payments',
                        'description' => 'Inspect payment ledgers and settlement status.',
                    ],
                    [
                        'name' => 'invoices.view',
                        'label' => 'View Invoices',
                        'description' => 'Inspect tax invoices and billing receipts.',
                    ],
                    [
                        'name' => 'refunds.view',
                        'label' => 'View Refunds',
                        'description' => 'Inspect refund requests and reconciliation queue.',
                    ],
                    [
                        'name' => 'refunds.approve',
                        'label' => 'Approve Refunds',
                        'description' => 'Authorize and process customer refunds.',
                        'critical' => true,
                    ],
                ],
            ],
            [
                'module' => 'Support & Reports (Upcoming)',
                'key' => 'support_reports',
                'permissions' => [
                    [
                        'name' => 'support.view',
                        'label' => 'View Support Tickets',
                        'description' => 'Access customer support queue.',
                    ],
                    [
                        'name' => 'support.assign',
                        'label' => 'Assign Support Tickets',
                        'description' => 'Assign support tickets to staff.',
                    ],
                    [
                        'name' => 'support.respond',
                        'label' => 'Respond to Tickets',
                        'description' => 'Post replies to customer support issues.',
                    ],
                    [
                        'name' => 'support.resolve',
                        'label' => 'Resolve Support Tickets',
                        'description' => 'Mark support tickets as resolved.',
                    ],
                    [
                        'name' => 'reports.view',
                        'label' => 'View Reports & Analytics',
                        'description' => 'View operational and financial reports.',
                    ],
                    [
                        'name' => 'reports.export',
                        'label' => 'Export Reports',
                        'description' => 'Export CSV/Excel operational and financial reports.',
                    ],
                ],
            ],
        ];
    }

    /**
     * Flatten all permission names defined in the registry.
     *
     * @return list<string>
     */
    public static function allNames(): array
    {
        $names = [];

        foreach (self::modules() as $module) {
            foreach ($module['permissions'] as $permission) {
                $names[] = $permission['name'];
            }
        }

        return $names;
    }

    /**
     * Critical permission names requiring elevated privilege / protection.
     *
     * @return list<string>
     */
    public static function criticalPermissions(): array
    {
        $critical = [];

        foreach (self::modules() as $module) {
            foreach ($module['permissions'] as $permission) {
                if (! empty($permission['critical'])) {
                    $critical[] = $permission['name'];
                }
            }
        }

        return $critical;
    }

    /**
     * Default permission assignments per canonical role.
     * Super Admin receives unrestricted access via Gate::before.
     *
     * @return array<string, list<string>>
     */
    public static function defaultRolePermissions(): array
    {
        return [
            AdminRole::Admin->value => [
                'dashboard.view',
                'staff.view',
                'staff.create',
                'staff.update',
                'staff.deactivate',
                'staff.assign-role',
                'staff.reset-password',
                'roles.view',
                'audit-logs.view',
                'orders.view',
                'orders.create',
                'orders.update',
                'orders.cancel',
                'orders.assign-delivery',
                'customers.view',
                'customers.create',
                'customers.update',
                'customers.activate',
                'customers.deactivate',
                'customers.suspend',
                'customers.manage-addresses',
                'customers.view-notes',
                'customers.create-notes',
                'customers.manage-preferences',
                'categories.view',
                'categories.create',
                'categories.update',
                'categories.reorder',
                'categories.toggle-status',
                'products.view',
                'products.create',
                'products.update',
                'products.toggle-status',
                'inventory.view',
                'inventory.adjust',
                'inventory.transfer',
                'inventory.approve-transfer',
                'deliveries.view',
                'deliveries.assign',
                'deliveries.reassign',
                'service-areas.view',
                'service-areas.create',
                'service-areas.update',
                'service-areas.activate',
                'service-areas.deactivate',
                'service-areas.test-pincode',
                'service-areas.link-customer-address',
                'payments.view',
                'invoices.view',
                'refunds.view',
                'support.view',
                'support.assign',
                'support.respond',
                'support.resolve',
                'reports.view',
                'reports.export',
            ],
            AdminRole::OrderManager->value => [
                'dashboard.view',
                'orders.view',
                'orders.create',
                'orders.update',
                'orders.cancel',
                'orders.assign-delivery',
                'customers.view',
                'customers.create',
                'customers.update',
                'customers.manage-addresses',
                'categories.view',
                'products.view',
                'inventory.view',
                'service-areas.view',
                'service-areas.test-pincode',
                'service-areas.link-customer-address',
            ],
            AdminRole::PackingStaff->value => [
                'dashboard.view',
                'orders.view',
                'orders.update',
                'inventory.view',
            ],
            AdminRole::DeliveryManager->value => [
                'dashboard.view',
                'orders.view',
                'orders.assign-delivery',
                'deliveries.view',
                'deliveries.assign',
                'deliveries.reassign',
                'deliveries.approve-reassignment',
                'service-areas.view',
                'service-areas.test-pincode',
            ],
            AdminRole::LocalStoreManager->value => [
                'dashboard.view',
                'orders.view',
                'orders.create',
                'orders.update',
                'categories.view',
                'products.view',
                'products.toggle-status',
                'inventory.view',
                'inventory.adjust',
                'inventory.transfer',
                'deliveries.view',
                'service-areas.view',
                'service-areas.test-pincode',
            ],
            AdminRole::DeliveryPartner->value => [
                'dashboard.view',
                'deliveries.view',
            ],
            AdminRole::SupportStaff->value => [
                'dashboard.view',
                'orders.view',
                'customers.view',
                'customers.manage-addresses',
                'customers.view-notes',
                'customers.create-notes',
                'customers.manage-preferences',
                'service-areas.view',
                'service-areas.test-pincode',
                'support.view',
                'support.respond',
                'support.resolve',
            ],
            AdminRole::AccountsStaff->value => [
                'dashboard.view',
                'orders.view',
                'payments.view',
                'invoices.view',
                'refunds.view',
                'refunds.approve',
                'reports.view',
                'reports.export',
            ],
        ];
    }
}
