<?php

namespace App\Enums;

enum NotificationDeliveryStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Sent => 'Sent',
            self::Failed => 'Failed',
            self::Skipped => 'Skipped',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Queued => 'preparing',
            self::Sent => 'ready',
            self::Failed => 'danger',
            self::Skipped => 'neutral',
        };
    }
}
