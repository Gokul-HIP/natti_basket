<?php

namespace App\Enums;

enum OrderAdminAdjustmentStatus: string
{
    case Active = 'active';
    case Voided = 'voided';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Active->value => 'Active',
            self::Voided->value => 'Voided',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
