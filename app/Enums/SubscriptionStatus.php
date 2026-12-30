<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case PendingPayment = 'pending_payment';
    case Upcoming = 'upcoming';
    case Active = 'active';
    case Paused = 'paused';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'Pending Payment',
            self::Upcoming => 'Upcoming',
            self::Active => 'Active',
            self::Paused => 'Paused',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function isLive(): bool
    {
        return match ($this) {
            self::PendingPayment, self::Upcoming, self::Active, self::Paused => true,
            self::Completed, self::Cancelled => false,
        };
    }

    /**
     * @return list<string>
     */
    public static function liveValues(): array
    {
        return [
            self::PendingPayment->value,
            self::Upcoming->value,
            self::Active->value,
            self::Paused->value,
        ];
    }
}
