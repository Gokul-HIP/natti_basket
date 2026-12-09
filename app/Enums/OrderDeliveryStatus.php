<?php

namespace App\Enums;

enum OrderDeliveryStatus: string
{
    case Unassigned = 'unassigned';
    case StoreAssigned = 'store_assigned';
    case PartnerAssigned = 'partner_assigned';
    case OutForDelivery = 'out_for_delivery';
    case DeliveryFailed = 'delivery_failed';
    case ReturnToStore = 'return_to_store';
    case ReturnedToStore = 'returned_to_store';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Unassigned->value => 'Unassigned',
            self::StoreAssigned->value => 'Store Assigned',
            self::PartnerAssigned->value => 'Partner Assigned',
            self::OutForDelivery->value => 'Out for Delivery',
            self::DeliveryFailed->value => 'Delivery Failed',
            self::ReturnToStore->value => 'Return to Store',
            self::ReturnedToStore->value => 'Returned to Store',
            self::Delivered->value => 'Delivered',
            self::Cancelled->value => 'Cancelled',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Unassigned => 'neutral',
            self::StoreAssigned => 'info',
            self::PartnerAssigned => 'info',
            self::OutForDelivery => 'warning',
            self::DeliveryFailed => 'danger',
            self::ReturnToStore => 'warning',
            self::ReturnedToStore => 'neutral',
            self::Delivered => 'success',
            self::Cancelled => 'danger',
        };
    }
}
