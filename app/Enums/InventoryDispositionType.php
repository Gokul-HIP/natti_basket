<?php

namespace App\Enums;

enum InventoryDispositionType: string
{
    case Returned = 'returned';
    case Lost = 'lost';
    case Damaged = 'damaged';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Returned->value => 'Returned to Source',
            self::Lost->value => 'Lost in Transit',
            self::Damaged->value => 'Damaged in Transit',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
