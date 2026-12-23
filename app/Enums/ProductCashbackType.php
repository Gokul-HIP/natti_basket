<?php

namespace App\Enums;

enum ProductCashbackType: string
{
    case None = 'none';
    case Percent = 'percent';
    case Fixed = 'fixed';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::None->value => 'No cashback',
            self::Percent->value => 'Percent of the paid line value',
            self::Fixed->value => 'Fixed amount per unit (per pack ordered)',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value];
    }
}
