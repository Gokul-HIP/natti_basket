<?php

namespace App\Enums;

enum RefundDestination: string
{
    case OriginalMethod = 'original_method';
    case Wallet = 'wallet';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::OriginalMethod->value => 'Original payment method',
            self::Wallet->value => 'Store wallet',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value];
    }
}
