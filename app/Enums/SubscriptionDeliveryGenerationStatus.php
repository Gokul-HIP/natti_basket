<?php

namespace App\Enums;

enum SubscriptionDeliveryGenerationStatus: string
{
    case Pending = 'pending';
    case Created = 'created';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Created => 'Created',
            self::Failed => 'Failed',
        };
    }
}
