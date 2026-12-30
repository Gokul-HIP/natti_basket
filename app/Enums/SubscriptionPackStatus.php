<?php

namespace App\Enums;

enum SubscriptionPackStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case OrdersCreated = 'orders_created';
    case PartiallyCreated = 'partially_created';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Published => 'Published',
            self::OrdersCreated => 'Orders created',
            self::PartiallyCreated => 'Partially created',
            self::Cancelled => 'Cancelled',
        };
    }

    public static function options(): array
    {
        return [
            self::Draft->value => 'Draft',
            self::Published->value => 'Published',
            self::OrdersCreated->value => 'Orders created',
            self::PartiallyCreated->value => 'Partially created',
            self::Cancelled->value => 'Cancelled',
        ];
    }
}
