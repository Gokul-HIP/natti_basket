<?php

namespace App\Enums;

enum CouponRedemptionStatus: string
{
    case Pending = 'pending';
    case Redeemed = 'redeemed';
    case Released = 'released';
    case Restored = 'restored';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Pending->value => 'Pending',
            self::Redeemed->value => 'Redeemed',
            self::Released->value => 'Released',
            self::Restored->value => 'Restored',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
