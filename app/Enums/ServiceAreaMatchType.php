<?php

namespace App\Enums;

enum ServiceAreaMatchType: string
{
    case Exact = 'exact';
    case StaffSelected = 'staff_selected';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Exact => 'Exact Match',
            self::StaffSelected => 'Staff Selected',
        };
    }
}
