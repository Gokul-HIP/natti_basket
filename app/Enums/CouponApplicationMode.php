<?php

namespace App\Enums;

enum CouponApplicationMode: string
{
    case Manual = 'manual';
    case Automatic = 'automatic';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Manual->value => 'Manual',
            self::Automatic->value => 'Automatic',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
