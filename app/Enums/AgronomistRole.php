<?php

namespace App\Enums;

enum AgronomistRole: string
{
    case Agronomist = 'Agronomist';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }
}
