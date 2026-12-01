<?php

namespace App\Enums;

enum AdminRole: string
{
    case SuperAdmin = 'Super Admin';
    case Admin = 'Admin';
    case OrderManager = 'Order Manager';
    case PackingStaff = 'Packing Staff';
    case DeliveryManager = 'Delivery Manager';
    case LocalStoreManager = 'Local Store Manager';
    case DeliveryPartner = 'Delivery Partner';
    case SupportStaff = 'Support Staff';
    case AccountsStaff = 'Accounts Staff';

    /**
     * Get all canonical role names.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }

    /**
     * Whether this role is protected from deletion or ordinary admin modification.
     */
    public function isProtected(): bool
    {
        return $this === self::SuperAdmin;
    }

    /**
     * Get a concise operational description for the role.
     */
    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Full platform ownership, security settings, and unrestricted administrative access.',
            self::Admin => 'Day-to-day operational management across storefront, catalogue, and fulfillment.',
            self::OrderManager => 'Order verification, manual order entry, and fulfillment queue coordination.',
            self::PackingStaff => 'Hub crate preparation, weighing, and dispatch readiness confirmation.',
            self::DeliveryManager => 'Fleet routing, wave scheduling, and delivery partner assignment.',
            self::LocalStoreManager => 'Regional hub inventory, walk-in orders, and local dispatch oversight.',
            self::DeliveryPartner => 'Last-mile delivery execution and proof-of-delivery updates.',
            self::SupportStaff => 'Customer service tickets, order issue resolution, and patron communication.',
            self::AccountsStaff => 'Payment reconciliation, refunds processing, and financial reporting.',
        };
    }
}
