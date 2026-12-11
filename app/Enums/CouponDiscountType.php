<?php

namespace App\Enums;

enum CouponDiscountType: string
{
    case Fixed = 'fixed';
    case Percentage = 'percentage';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Fixed->value => 'Fixed',
            self::Percentage->value => 'Percentage',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
