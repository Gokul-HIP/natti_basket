<?php

namespace App\Enums;

enum SubscriptionPackResultStatus: string
{
    case Created = 'created';
    case CreatedPartial = 'created_partial';
    case Skipped = 'skipped';
    case WaitingForStock = 'waiting_for_stock';
    case NeedsAttention = 'needs_attention';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Order created',
            self::CreatedPartial => 'Created (partial)',
            self::Skipped => 'Skipped',
            self::WaitingForStock => 'Waiting for stock',
            self::NeedsAttention => 'Needs attention',
            self::Cancelled => 'Cancelled',
        };
    }
}
