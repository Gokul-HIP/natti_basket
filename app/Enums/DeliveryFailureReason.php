<?php

namespace App\Enums;

enum DeliveryFailureReason: string
{
    case StoreDamaged = 'store_damaged';
    case DeliveryPartnerDelay = 'delivery_partner_delay';
    case ShortExpiry = 'short_expiry';
    case CustomerUnavailable = 'customer_unavailable';
    case CustomerRefused = 'customer_refused';
    case AddressIssue = 'address_issue';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::StoreDamaged->value => 'Store Damaged',
            self::DeliveryPartnerDelay->value => 'Delivery Partner Delay',
            self::ShortExpiry->value => 'Short Expiry',
            self::CustomerUnavailable->value => 'Customer Unavailable',
            self::CustomerRefused->value => 'Customer Refused',
            self::AddressIssue->value => 'Address Issue',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
