<?php

namespace App\Support;

use App\Enums\AdminRole;
use App\Enums\AgronomistRole;
use Spatie\Permission\Models\Permission;

class AdminNavigation
{
    /**
     * Build the permission-ready navigation groups for the Naatibasket admin sidebar.
     *
     * Each item can specify:
     * - label: Display label
     * - icon: Material Symbols Outlined icon name
     * - route: Named route when implemented (null for Phase 2+ placeholders)
     * - active_patterns: Route name patterns used to detect active state
     * - permission: Future Spatie permission name (null = accessible to authenticated admin users)
     * - roles: Optional allowed role names for coarse-grained role checks
     * - badge: Optional static/status badge label
     *
     * @return list<array{
     *     group: string,
     *     key: string,
     *     items: list<array{
     *         label: string,
     *         icon: string,
     *         route: ?string,
     *         active_patterns: list<string>,
     *         permission: ?string,
     *         roles: list<string>,
     *         badge: ?string
     *     }>
     * }>
     */
    public static function groups(): array
    {
        return [
            [
                'group' => 'Overview',
                'key' => 'overview',
                'items' => [
                    [
                        'label' => 'Dashboard',
                        'icon' => 'dashboard',
                        'route' => 'admin.dashboard',
                        'active_patterns' => ['admin.dashboard'],
                        'permission' => null,
                        'roles' => [],
                        'badge' => null,
                    ],
                ],
            ],
            [
                'group' => 'Sales Management',
                'key' => 'sales-management',
                'items' => [
                    [
                        'label' => 'Orders',
                        'icon' => 'receipt_long',
                        'route' => 'admin.orders.index',
                        'active_patterns' => ['admin.orders.index', 'admin.orders.show'],
                        'permission' => 'orders.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::OrderManager->value, AdminRole::PackingStaff->value, AdminRole::LocalStoreManager->value, AdminRole::AccountsStaff->value, AdminRole::SupportStaff->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Create Manual Order',
                        'icon' => 'add_shopping_cart',
                        'route' => 'admin.orders.create',
                        'active_patterns' => ['admin.orders.create'],
                        'permission' => 'orders.create',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::OrderManager->value, AdminRole::LocalStoreManager->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Refund Policies',
                        'icon' => 'policy',
                        'route' => 'admin.orders.refund-policies',
                        'active_patterns' => ['admin.orders.refund-policies'],
                        'permission' => 'orders.manage-refund-policy',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Customers',
                        'icon' => 'group',
                        'route' => 'admin.customers.index',
                        'active_patterns' => ['admin.customers.*'],
                        'permission' => 'customers.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::OrderManager->value, AdminRole::SupportStaff->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Customer Addresses',
                        'icon' => 'pin_drop',
                        'route' => 'admin.customer-addresses.index',
                        'active_patterns' => ['admin.customer-addresses.*'],
                        'permission' => 'customers.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::OrderManager->value, AdminRole::SupportStaff->value],
                        'badge' => null,
                    ],
                ],
            ],
            [
                'group' => 'Promotions',
                'key' => 'promotions',
                'items' => [
                    [
                        'label' => 'Coupons',
                        'icon' => 'sell',
                        'route' => 'admin.coupons.index',
                        'active_patterns' => ['admin.coupons.*'],
                        'permission' => 'coupons.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::OrderManager->value, AdminRole::AccountsStaff->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Cashback',
                        'icon' => 'redeem',
                        'route' => 'admin.cashback.index',
                        'active_patterns' => ['admin.cashback.*'],
                        'permission' => 'cashback.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::AccountsStaff->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Referrals',
                        'icon' => 'group_add',
                        'route' => 'admin.referrals.index',
                        'active_patterns' => ['admin.referrals.*'],
                        'permission' => 'referral.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::AccountsStaff->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Deal of the Day',
                        'icon' => 'local_offer',
                        'route' => 'admin.deals.index',
                        'active_patterns' => ['admin.deals.*'],
                        'permission' => 'deals.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Last-Minute Additions',
                        'icon' => 'bolt',
                        'route' => 'admin.last-minute-additions.index',
                        'active_patterns' => ['admin.last-minute-additions.*'],
                        'permission' => 'last-minute-additions.manage',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Free Gifts',
                        'icon' => 'card_giftcard',
                        'route' => 'admin.free-gifts.index',
                        'active_patterns' => ['admin.free-gifts.*'],
                        'permission' => 'free-gifts.manage',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Weekly Vegetable Baskets',
                        'icon' => 'shopping_basket',
                        'route' => 'admin.weekly-baskets.index',
                        'active_patterns' => ['admin.weekly-baskets.*'],
                        'permission' => 'weekly-baskets.manage',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                ],
            ],
            [
                'group' => 'Subscriptions',
                'key' => 'subscriptions',
                'items' => [
                    [
                        'label' => 'Subscribers',
                        'icon' => 'event_repeat',
                        'route' => 'admin.subscriptions.index',
                        'active_patterns' => ['admin.subscriptions.index', 'admin.subscriptions.show', 'admin.subscriptions.settings'],
                        'permission' => 'subscriptions.manage',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Daily Packs',
                        'icon' => 'inventory_2',
                        'route' => 'admin.subscriptions.packs.index',
                        'active_patterns' => ['admin.subscriptions.packs.*'],
                        'permission' => 'subscriptions.manage',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                ],
            ],
            [
                'group' => 'Catalogue',
                'key' => 'catalogue',
                'items' => [
                    [
                        'label' => 'Products',
                        'icon' => 'spa',
                        'route' => 'admin.products.index',
                        'active_patterns' => ['admin.products.*'],
                        'permission' => 'products.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::LocalStoreManager->value, AdminRole::OrderManager->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Categories',
                        'icon' => 'category',
                        'route' => 'admin.categories.index',
                        'active_patterns' => ['admin.categories.*'],
                        'permission' => 'categories.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::LocalStoreManager->value, AdminRole::OrderManager->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Agronomists',
                        'icon' => 'verified_user',
                        'route' => 'admin.agronomists.index',
                        'active_patterns' => ['admin.agronomists.*'],
                        'permission' => 'agronomists.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Product Verification',
                        'icon' => 'fact_check',
                        'route' => 'admin.product-verifications.index',
                        'active_patterns' => ['admin.product-verifications.*'],
                        'permission' => 'product-verifications.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Recipes',
                        'icon' => 'menu_book',
                        'route' => 'admin.recipes.index',
                        'active_patterns' => ['admin.recipes.*'],
                        'permission' => 'recipes.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Blog',
                        'icon' => 'edit_note',
                        'route' => 'admin.blogs.index',
                        'active_patterns' => ['admin.blogs.*'],
                        'permission' => 'blogs.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Inventory',
                        'icon' => 'inventory_2',
                        'route' => 'admin.inventory.index',
                        'active_patterns' => ['admin.inventory.*'],
                        'permission' => 'inventory.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::OrderManager->value, AdminRole::PackingStaff->value, AdminRole::LocalStoreManager->value],
                        'badge' => null,
                    ],
                ],
            ],
            [
                'group' => 'Delivery Operations',
                'key' => 'delivery-operations',
                'items' => [
                    [
                        'label' => 'Delivery Management',
                        'icon' => 'local_shipping',
                        'route' => 'admin.deliveries.index',
                        'active_patterns' => ['admin.deliveries.*'],
                        'permission' => 'deliveries.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::DeliveryManager->value, AdminRole::LocalStoreManager->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Local Stores',
                        'icon' => 'storefront',
                        'route' => 'admin.local-stores.index',
                        'active_patterns' => ['admin.local-stores.*'],
                        'permission' => ['local-stores.view', 'local-stores.view-own'],
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::LocalStoreManager->value, AdminRole::DeliveryManager->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Delivery Partners',
                        'icon' => 'handshake',
                        'route' => 'admin.delivery-partners.index',
                        'active_patterns' => ['admin.delivery-partners.*'],
                        'permission' => 'delivery-partners.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::DeliveryManager->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Partner Workspace',
                        'icon' => 'two_wheeler',
                        'route' => 'admin.partner.dashboard',
                        'active_patterns' => ['admin.partner.*'],
                        'permission' => 'delivery-partners.workspace',
                        'roles' => [AdminRole::DeliveryPartner->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Service Areas',
                        'icon' => 'near_me',
                        'route' => 'admin.service-areas.index',
                        'active_patterns' => ['admin.service-areas.*'],
                        'permission' => 'service-areas.view',
                        'roles' => [
                            AdminRole::SuperAdmin->value,
                            AdminRole::Admin->value,
                            AdminRole::OrderManager->value,
                            AdminRole::DeliveryManager->value,
                            AdminRole::LocalStoreManager->value,
                            AdminRole::SupportStaff->value,
                        ],
                        'badge' => null,
                    ],
                ],
            ],
            [
                'group' => 'Finance',
                'key' => 'finance',
                'items' => [
                    [
                        'label' => 'Payments',
                        'icon' => 'payments',
                        'route' => 'admin.payments.index',
                        'active_patterns' => ['admin.payments.*'],
                        'permission' => 'payments.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::AccountsStaff->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Refunds',
                        'icon' => 'currency_exchange',
                        'route' => 'admin.refunds.index',
                        'active_patterns' => ['admin.refunds.*'],
                        'permission' => 'refunds.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::AccountsStaff->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Reports & Analytics',
                        'icon' => 'query_stats',
                        'route' => 'admin.reports.index',
                        'active_patterns' => ['admin.reports.*'],
                        'permission' => 'reports.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::AccountsStaff->value],
                        'badge' => null,
                    ],
                ],
            ],
            [
                'group' => 'Customer Service',
                'key' => 'customer-service',
                'items' => [
                    [
                        'label' => 'Support Tickets',
                        'icon' => 'support_agent',
                        'route' => 'admin.support-tickets.index',
                        'active_patterns' => ['admin.support-tickets.*'],
                        'permission' => 'support.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value, AdminRole::SupportStaff->value],
                        'badge' => null,
                    ],
                ],
            ],
            [
                'group' => 'Administration',
                'key' => 'administration',
                'items' => [
                    [
                        'label' => 'Staff Management',
                        'icon' => 'admin_panel_settings',
                        'route' => 'admin.staff.index',
                        'active_patterns' => ['admin.staff.*'],
                        'permission' => 'staff.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Roles & Permissions',
                        'icon' => 'verified_user',
                        'route' => 'admin.roles.index',
                        'active_patterns' => ['admin.roles.*'],
                        'permission' => 'roles.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Activity Logs',
                        'icon' => 'history',
                        'route' => 'admin.audit-logs.index',
                        'active_patterns' => ['admin.audit-logs.*'],
                        'permission' => 'audit-logs.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'My Profile',
                        'icon' => 'manage_accounts',
                        'route' => 'admin.profile',
                        'active_patterns' => ['admin.profile'],
                        'permission' => null,
                        'roles' => [],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Notifications',
                        'icon' => 'notifications',
                        'route' => 'admin.notifications.index',
                        'active_patterns' => ['admin.notifications.*'],
                        'permission' => 'notifications.view',
                        'roles' => [
                            AdminRole::SuperAdmin->value,
                            AdminRole::Admin->value,
                            AdminRole::OrderManager->value,
                            AdminRole::AccountsStaff->value,
                            AdminRole::DeliveryManager->value,
                            AdminRole::LocalStoreManager->value,
                            AdminRole::SupportStaff->value,
                        ],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Settings',
                        'icon' => 'settings',
                        'route' => 'admin.settings.index',
                        'active_patterns' => ['admin.settings.*'],
                        'permission' => 'settings.view',
                        'roles' => [AdminRole::SuperAdmin->value, AdminRole::Admin->value],
                        'badge' => null,
                    ],
                ],
            ],
            [
                'group' => 'Agronomist Portal',
                'key' => 'agronomist-portal',
                'items' => [
                    [
                        'label' => 'Portal Dashboard',
                        'icon' => 'dashboard',
                        'route' => 'agronomist.dashboard',
                        'active_patterns' => ['agronomist.dashboard'],
                        'permission' => 'agronomist.portal',
                        'roles' => [AgronomistRole::Agronomist->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Assigned Products',
                        'icon' => 'inventory_2',
                        'route' => 'agronomist.products.index',
                        'active_patterns' => ['agronomist.products.*'],
                        'permission' => 'agronomist.view-assigned',
                        'roles' => [AgronomistRole::Agronomist->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'Review History',
                        'icon' => 'history',
                        'route' => 'agronomist.history',
                        'active_patterns' => ['agronomist.history'],
                        'permission' => 'agronomist.view-history',
                        'roles' => [AgronomistRole::Agronomist->value],
                        'badge' => null,
                    ],
                    [
                        'label' => 'My Profile',
                        'icon' => 'verified_user',
                        'route' => 'agronomist.profile',
                        'active_patterns' => ['agronomist.profile'],
                        'permission' => 'agronomist.portal',
                        'roles' => [AgronomistRole::Agronomist->value],
                        'badge' => null,
                    ],
                ],
            ],
        ];
    }

    /**
     * Determine if a navigation item should be visible to the given user.
     *
     * In Phase 1 (before the full permission matrix is seeded), items remain visible
     * when the user has no roles yet or is Super Admin / Admin, while honoring future
     * permission and role assignments when present.
     *
     * @param  array{permission: ?string, roles: list<string>}  $item
     */
    public static function isVisibleTo(mixed $user, array $item): bool
    {
        if (! $user) {
            return false;
        }

        $isAgronomist = method_exists($user, 'hasRole') && $user->hasRole(AgronomistRole::Agronomist->value);
        $isAgronomistItem = $item['roles'] === [AgronomistRole::Agronomist->value];

        if ($isAgronomistItem && ! $isAgronomist) {
            return false;
        }

        if ($isAgronomist && ! $isAgronomistItem) {
            return false;
        }

        if ($item['permission'] === null && $item['roles'] === []) {
            return true;
        }

        try {
            if (! method_exists($user, 'hasRole')) {
                return true;
            }

            if ($user->hasRole(AdminRole::SuperAdmin->value)) {
                return true;
            }

            // If roles have not been assigned yet in Phase 1, show the full operations shell
            if ($user->roles()->count() === 0) {
                return true;
            }

            if ($item['permission'] !== null && method_exists($user, 'hasPermissionTo')) {
                try {
                    $permissions = is_array($item['permission']) ? $item['permission'] : [$item['permission']];
                    $existing = Permission::whereIn('name', $permissions)->pluck('name')->all();

                    if ($existing !== []) {
                        foreach ($existing as $permissionName) {
                            if ($user->hasPermissionTo($permissionName)) {
                                return true;
                            }
                        }

                        return false;
                    }
                } catch (\Throwable) {
                    // Fall back to coarse role check if permissions table is not yet seeded.
                }
            }

            if ($item['roles'] !== []) {
                return $user->hasAnyRole($item['roles']);
            }
        } catch (\Throwable) {
            // Gracefully degrade if Spatie permission tables are not migrated yet.
            return true;
        }

        return true;
    }

    /**
     * Determine whether a navigation item matches the active route.
     *
     * @param  list<string>  $patterns
     */
    public static function isActive(array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (request()->routeIs($pattern)) {
                return true;
            }
        }

        return false;
    }
}
