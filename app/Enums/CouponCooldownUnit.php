<?php

namespace App\Enums;

enum CouponCooldownUnit: string
{
    case Minutes = 'minutes';
    case Hours = 'hours';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Minutes->value => 'Minutes',
            self::Hours->value => 'Hours',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
