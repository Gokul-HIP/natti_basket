<?php

namespace App\Enums;

enum SubscriptionDeliveryStatus: string
{
    case Scheduled = 'scheduled';
    case Delivered = 'delivered';
    case SkippedVacation = 'skipped_vacation';
    case SkippedHoliday = 'skipped_holiday';
    case Failed = 'failed';
    case MissedOutOfStock = 'missed_out_of_stock';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Delivered => 'Delivered',
            self::SkippedVacation => 'Skipped (Vacation)',
            self::SkippedHoliday => 'Skipped (Holiday)',
            self::Failed => 'Failed',
            self::MissedOutOfStock => 'Missed (out of stock)',
            self::Cancelled => 'Cancelled',
        };
    }
}
