<?php

namespace App\Enums;

enum StorePartnerAssignmentMode: string
{
    case Automatic = 'automatic';
    case Manual = 'manual';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Automatic->value => 'Automatic Partner Selection',
            self::Manual->value => 'Manual Partner Selection',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
