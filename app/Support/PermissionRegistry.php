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
                'module' => 'Orders',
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
                    [
                        'name' => 'orders.manage-returns',
                        'label' => 'Manage Order Returns',
                        'description' => 'Receive, inspect, and restock failed-delivery order returns.',
                    ],
                    [
                        'name' => 'orders.manage-refund-policy',
                        'label' => 'Manage Delivery Refund Policy',
                        'description' => 'Configure delivery-failure refund percentages and policies.',
                        'critical' => true,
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
                    [
                        'name' => 'wallet.view',
                        'label' => 'View Customer Wallets',
                        'description' => 'View a customer wallet balance and its transaction history.',
                    ],
                    [
                        'name' => 'wallet.adjust',
                        'label' => 'Adjust Customer Wallets',
                        'description' => 'Manually credit or debit a customer wallet with a recorded reason.',
                        'critical' => true,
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
                        'name' => 'products.manage-highlights',
                        'label' => 'Manage Product Highlights',
                        'description' => 'Add, edit, reorder, and toggle product highlights.',
                    ],
                    [
                        'name' => 'products.manage-nutrition',
                        'label' => 'Manage Product Nutrition',
                        'description' => 'Configure product serving basis and nutrition facts.',
                    ],
                    [
                        'name' => 'agronomists.view',
                        'label' => 'View Agronomists',
                        'description' => 'View agronomist profiles and verification history.',
                    ],
                    [
                        'name' => 'agronomists.create',
                        'label' => 'Create Agronomists',
                        'description' => 'Add new qualified agronomist profiles.',
                    ],
                    [
                        'name' => 'agronomists.update',
                        'label' => 'Update Agronomists',
                        'description' => 'Edit agronomist profile details and photos.',
                    ],
                    [
                        'name' => 'agronomists.toggle-status',
                        'label' => 'Toggle Agronomist Status',
                        'description' => 'Activate or deactivate agronomist profiles.',
                    ],
                    [
                        'name' => 'agronomists.manage-account',
                        'label' => 'Manage Agronomist Portal Accounts',
                        'description' => 'Create, link, activate, suspend, and reset agronomist portal login accounts.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'product-verifications.view',
                        'label' => 'View Product Verifications',
                        'description' => 'View agronomist product verification records and history.',
                    ],
                    [
                        'name' => 'product-verifications.create',
                        'label' => 'Create Product Verifications',
                        'description' => 'Record new agronomist product verifications.',
                    ],
                    [
                        'name' => 'product-verifications.update',
                        'label' => 'Update Product Verifications',
                        'description' => 'Update or supersede product verification statuses.',
                    ],
                    [
                        'name' => 'product-verifications.assign',
                        'label' => 'Assign Products to Agronomists',
                        'description' => 'Assign or reassign products to eligible agronomists for review.',
                    ],
                    [
                        'name' => 'product-verifications.review-submissions',
                        'label' => 'Review Agronomist Submissions',
                        'description' => 'Inspect agronomist review decisions, remarks, and supporting documents.',
                    ],
                    [
                        'name' => 'product-verifications.approve',
                        'label' => 'Approve Product Verifications',
                        'description' => 'Grant final admin approval for Verified agronomist submissions.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'product-verifications.reject',
                        'label' => 'Return or Reject Product Verifications',
                        'description' => 'Return submissions for further review or reject verification submissions.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'agronomist.portal',
                        'label' => 'Access Agronomist Portal',
                        'description' => 'Log in to the isolated Agronomist Portal.',
                    ],
                    [
                        'name' => 'agronomist.view-assigned',
                        'label' => 'View Assigned Products (Agronomist)',
                        'description' => 'View products assigned to the authenticated agronomist.',
                    ],
                    [
                        'name' => 'agronomist.submit-review',
                        'label' => 'Submit Agronomist Review',
                        'description' => 'Submit Verified or Needs Review recommendations on assigned products.',
                    ],
                    [
                        'name' => 'agronomist.view-history',
                        'label' => 'View Agronomist Review History',
                        'description' => 'View past verification submissions and final admin outcomes.',
                    ],
                    [
                        'name' => 'recipes.view',
                        'label' => 'View Recipes',
                        'description' => 'View recipes, ingredients, steps, and linked products.',
                    ],
                    [
                        'name' => 'recipes.create',
                        'label' => 'Create Recipes',
                        'description' => 'Create new culinary recipes and link products.',
                    ],
                    [
                        'name' => 'recipes.update',
                        'label' => 'Update Recipes',
                        'description' => 'Edit existing recipes, ingredients, and product links.',
                    ],
                    [
                        'name' => 'recipes.publish',
                        'label' => 'Publish / Unpublish Recipes',
                        'description' => 'Publish or unpublish recipes for customer visibility.',
                    ],
                    [
                        'name' => 'recipes.archive',
                        'label' => 'Archive Recipes',
                        'description' => 'Archive recipes that are no longer active.',
                    ],
                    [
                        'name' => 'blogs.view',
                        'label' => 'View Blogs',
                        'description' => 'Browse blog posts and preview them, including disabled posts.',
                    ],
                    [
                        'name' => 'blogs.create',
                        'label' => 'Create Blogs',
                        'description' => 'Write new blog posts for the storefront.',
                    ],
                    [
                        'name' => 'blogs.update',
                        'label' => 'Update Blogs',
                        'description' => 'Edit blog posts and enable or disable them.',
                    ],
                    [
                        'name' => 'blogs.delete',
                        'label' => 'Delete Blogs',
                        'description' => 'Permanently delete blog posts.',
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
                'module' => 'Local Stores Management',
                'key' => 'local-stores',
                'permissions' => [
                    [
                        'name' => 'local-stores.view',
                        'label' => 'View All Local Stores',
                        'description' => 'View all local stores, profiles, coverage, and linked partners.',
                    ],
                    [
                        'name' => 'local-stores.view-own',
                        'label' => 'View Assigned Local Store',
                        'description' => 'View only the local store assigned to the staff account.',
                    ],
                    [
                        'name' => 'local-stores.create',
                        'label' => 'Create Local Stores',
                        'description' => 'Create local stores and assign initial coverage.',
                    ],
                    [
                        'name' => 'local-stores.update',
                        'label' => 'Update Local Stores',
                        'description' => 'Edit local store details and address.',
                    ],
                    [
                        'name' => 'local-stores.toggle-status',
                        'label' => 'Activate / Deactivate Local Stores',
                        'description' => 'Toggle local store operating status.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'local-stores.manage-staff',
                        'label' => 'Manage Store Staff',
                        'description' => 'Create, edit, deactivate, and reset local store staff accounts.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'local-stores.manage-partners',
                        'label' => 'Manage Store Delivery Partners',
                        'description' => 'Link or unlink active delivery partners on authorized stores.',
                    ],
                    [
                        'name' => 'local-stores.manage-coverage',
                        'label' => 'Manage Store Service-Area Coverage',
                        'description' => 'Assign active service areas to local stores.',
                    ],
                    [
                        'name' => 'local-stores.manage-assignment-settings',
                        'label' => 'Manage Store Assignment Settings',
                        'description' => 'Configure store auto-assignment and automatic/manual partner selection mode.',
                    ],
                ],
            ],
            [
                'module' => 'Delivery Partners Management',
                'key' => 'delivery-partners',
                'permissions' => [
                    [
                        'name' => 'delivery-partners.view',
                        'label' => 'View Delivery Partners',
                        'description' => 'View delivery partner profiles, coverage, and store links.',
                    ],
                    [
                        'name' => 'delivery-partners.create',
                        'label' => 'Create Delivery Partners',
                        'description' => 'Register new delivery partners and user credentials.',
                    ],
                    [
                        'name' => 'delivery-partners.update',
                        'label' => 'Update Delivery Partners',
                        'description' => 'Edit delivery partner vehicle, photo, and profile details.',
                    ],
                    [
                        'name' => 'delivery-partners.toggle-status',
                        'label' => 'Activate / Deactivate Delivery Partners',
                        'description' => 'Toggle delivery partner operational profile status.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'delivery-partners.manage-availability',
                        'label' => 'Manage Partner Availability',
                        'description' => 'Update partner availability (Available, Unavailable, On Leave).',
                    ],
                    [
                        'name' => 'delivery-partners.manage-coverage',
                        'label' => 'Manage Partner Service-Area Coverage',
                        'description' => 'Assign active service areas to delivery partners.',
                    ],
                    [
                        'name' => 'delivery-partners.manage-assignment-settings',
                        'label' => 'Manage Partner Auto-Assignment',
                        'description' => 'Configure independent partner auto-assignment eligibility.',
                    ],
                    [
                        'name' => 'delivery-partners.workspace',
                        'label' => 'Access Delivery Partner Workspace',
                        'description' => 'Access the mobile-friendly delivery partner dashboard and profile.',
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
                'module' => 'Finance',
                'key' => 'finance',
                'permissions' => [
                    [
                        'name' => 'payments.view',
                        'label' => 'View Payments',
                        'description' => 'Inspect payment ledgers and settlement status.',
                    ],
                    [
                        'name' => 'payments.reconcile',
                        'label' => 'Reconcile Payment Mismatches',
                        'description' => 'Resolve gateway-reversed or mismatched payment reconciliation cases.',
                        'critical' => true,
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
                        'name' => 'refunds.create',
                        'label' => 'Initiate Refunds',
                        'description' => 'Create refund requests for eligible orders.',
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
                'module' => 'Support & Reports',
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
                        'name' => 'reports.financial.view',
                        'label' => 'View Financial Metrics',
                        'description' => 'View revenue totals, financial charts, sales-source revenue, and product sales values.',
                    ],
                    [
                        'name' => 'reports.export',
                        'label' => 'Export Reports',
                        'description' => 'Export CSV/Excel operational and financial reports.',
                    ],
                ],
            ],
            [
                'module' => 'Promotions',
                'key' => 'promotions',
                'permissions' => [
                    [
                        'name' => 'coupons.view',
                        'label' => 'View Coupons',
                        'description' => 'Browse coupon configurations and redemption status.',
                    ],
                    [
                        'name' => 'coupons.manage',
                        'label' => 'Manage Coupons',
                        'description' => 'Create and update coupons, limits, cooldown, and eligibility.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'cashback.view',
                        'label' => 'View Cashback',
                        'description' => 'View the cashback page: totals, product cashback and the current settings.',
                    ],
                    [
                        'name' => 'cashback.manage',
                        'label' => 'Manage Cashback Settings',
                        'description' => 'Switch cashback on or off and set the minimum order amount that earns it.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'referral.view',
                        'label' => 'View Referrals',
                        'description' => 'View the referral page: totals, referral list, settings and a customer\'s referral panel.',
                    ],
                    [
                        'name' => 'referral.manage',
                        'label' => 'Manage Referrals',
                        'description' => 'Switch the referral program on or off, set reward amounts and rules, and reject a pending referral.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'deals.view',
                        'label' => 'View Deal Campaigns',
                        'description' => 'Browse Deal of the Day campaigns and product rows.',
                    ],
                    [
                        'name' => 'deals.manage',
                        'label' => 'Manage Deal Campaigns',
                        'description' => 'Create and update Deal of the Day campaigns and product pricing.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'last-minute-additions.manage',
                        'label' => 'Manage Last-Minute Additions',
                        'description' => 'Configure Last-Minute Addition product windows.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'free-gifts.manage',
                        'label' => 'Manage Free Gifts',
                        'description' => 'Configure cart free-gift milestones, products, and packages.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'weekly-baskets.manage',
                        'label' => 'Manage Weekly Vegetable Baskets',
                        'description' => 'Configure weekly vegetable baskets, components, schedule, and prices.',
                        'critical' => true,
                    ],
                    [
                        'name' => 'delivery-instructions.manage',
                        'label' => 'Manage Delivery Instructions',
                        'description' => 'Configure predefined delivery instruction options.',
                    ],
                    [
                        'name' => 'orders.apply-coupon',
                        'label' => 'Apply Manual Coupon on Orders',
                        'description' => 'Enter a manual coupon code when creating or editing admin orders.',
                    ],
                    [
                        'name' => 'orders.admin-adjustments',
                        'label' => 'Apply Admin Order Adjustments',
                        'description' => 'Apply or void pre-capture admin ad-hoc discount adjustments.',
                        'critical' => true,
                    ],
                ],
            ],
            [
                'module' => 'System Settings',
                'key' => 'settings',
                'permissions' => [
                    [
                        'name' => 'settings.view',
                        'label' => 'View System Settings',
                        'description' => 'Inspect configurable order and maintenance settings.',
                    ],
                    [
                        'name' => 'settings.update',
                        'label' => 'Update System Settings',
                        'description' => 'Modify minimum order value and toggle system maintenance mode.',
                        'critical' => true,
                    ],
                ],
            ],
            [
                'module' => 'Notifications',
                'key' => 'notifications',
                'permissions' => [
                    [
                        'name' => 'notifications.view',
                        'label' => 'View Notifications',
                        'description' => 'Open the Admin notification centre and topbar bell.',
                    ],
                    [
                        'name' => 'notifications.manage',
                        'label' => 'Manage Notifications',
                        'description' => 'Mark notifications as read individually or in bulk.',
                    ],
                    [
                        'name' => 'notifications.settings.view',
                        'label' => 'View Notification Settings',
                        'description' => 'Inspect per-type enablement, channels, and recipient roles.',
                    ],
                    [
                        'name' => 'notifications.settings.update',
                        'label' => 'Update Notification Settings',
                        'description' => 'Change notification type enablement, channels, and recipient roles.',
                        'critical' => true,
                    ],
                ],
            ],
            [
                'module' => 'Subscriptions',
                'key' => 'subscriptions',
                'permissions' => [
                    [
                        'name' => 'subscriptions.manage',
                        'label' => 'Manage Subscriptions',
                        'description' => 'Configure subscription pricing tiers, slots, holidays, and rules.',
                        'critical' => true,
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
                'orders.manage-returns',
                'orders.manage-refund-policy',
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
                'wallet.view',
                'wallet.adjust',
                'categories.view',
                'categories.create',
                'categories.update',
                'categories.reorder',
                'categories.toggle-status',
                'products.view',
                'products.create',
                'products.update',
                'products.toggle-status',
                'products.manage-highlights',
                'products.manage-nutrition',
                'agronomists.view',
                'agronomists.create',
                'agronomists.update',
                'agronomists.toggle-status',
                'agronomists.manage-account',
                'product-verifications.view',
                'product-verifications.create',
                'product-verifications.update',
                'product-verifications.assign',
                'product-verifications.review-submissions',
                'product-verifications.approve',
                'product-verifications.reject',
                'recipes.view',
                'recipes.create',
                'recipes.update',
                'recipes.publish',
                'recipes.archive',
                'blogs.view',
                'blogs.create',
                'blogs.update',
                'blogs.delete',
                'inventory.view',
                'inventory.adjust',
                'inventory.transfer',
                'inventory.approve-transfer',
                'deliveries.view',
                'deliveries.assign',
                'deliveries.reassign',
                'local-stores.view',
                'local-stores.create',
                'local-stores.update',
                'local-stores.toggle-status',
                'local-stores.manage-staff',
                'local-stores.manage-partners',
                'local-stores.manage-coverage',
                'local-stores.manage-assignment-settings',
                'delivery-partners.view',
                'delivery-partners.create',
                'delivery-partners.update',
                'delivery-partners.toggle-status',
                'delivery-partners.manage-availability',
                'delivery-partners.manage-coverage',
                'delivery-partners.manage-assignment-settings',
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
                'refunds.create',
                'support.view',
                'support.assign',
                'support.respond',
                'support.resolve',
                'reports.view',
                'reports.financial.view',
                'reports.export',
                'settings.view',
                'settings.update',
                'notifications.view',
                'notifications.manage',
                'notifications.settings.view',
                'notifications.settings.update',
                'coupons.view',
                'coupons.manage',
                'cashback.view',
                'cashback.manage',
                'referral.view',
                'referral.manage',
                'deals.view',
                'deals.manage',
                'last-minute-additions.manage',
                'free-gifts.manage',
                'weekly-baskets.manage',
                'delivery-instructions.manage',
                'orders.apply-coupon',
                'orders.admin-adjustments',
                'subscriptions.manage',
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
                'coupons.view',
                'orders.apply-coupon',
                'notifications.view',
                'notifications.manage',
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
                'local-stores.view',
                'local-stores.manage-partners',
                'local-stores.manage-coverage',
                'local-stores.manage-assignment-settings',
                'delivery-partners.view',
                'delivery-partners.create',
                'delivery-partners.update',
                'delivery-partners.toggle-status',
                'delivery-partners.manage-availability',
                'delivery-partners.manage-coverage',
                'delivery-partners.manage-assignment-settings',
                'service-areas.view',
                'service-areas.test-pincode',
                'notifications.view',
                'notifications.manage',
            ],
            AdminRole::LocalStoreManager->value => [
                'dashboard.view',
                'orders.view',
                'orders.create',
                'orders.update',
                'orders.manage-returns',
                'categories.view',
                'products.view',
                'products.toggle-status',
                'inventory.view',
                'inventory.adjust',
                'inventory.transfer',
                'deliveries.view',
                'local-stores.view-own',
                'local-stores.manage-partners',
                'delivery-partners.view',
                'service-areas.view',
                'service-areas.test-pincode',
                'notifications.view',
                'notifications.manage',
            ],
            AdminRole::DeliveryPartner->value => [
                'dashboard.view',
                'deliveries.view',
                'delivery-partners.workspace',
                'delivery-partners.manage-availability',
            ],
            AdminRole::SupportStaff->value => [
                'dashboard.view',
                'orders.view',
                'customers.view',
                'customers.manage-addresses',
                'customers.view-notes',
                'customers.create-notes',
                'customers.manage-preferences',
                'wallet.view',
                'service-areas.view',
                'service-areas.test-pincode',
                'support.view',
                'support.respond',
                'support.resolve',
                'notifications.view',
                'notifications.manage',
            ],
            AdminRole::AccountsStaff->value => [
                'dashboard.view',
                'orders.view',
                'payments.view',
                'payments.reconcile',
                'invoices.view',
                'refunds.view',
                'refunds.create',
                'refunds.approve',
                'wallet.view',
                'wallet.adjust',
                'reports.view',
                'reports.financial.view',
                'reports.export',
                'coupons.view',
                'cashback.view',
                'cashback.manage',
                'referral.view',
                'referral.manage',
                'notifications.view',
                'notifications.manage',
            ],
        ];
    }
}
