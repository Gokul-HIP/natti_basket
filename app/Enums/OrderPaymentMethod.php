<?php

namespace App\Enums;

enum OrderPaymentMethod: string
{
    case Upi = 'upi';
    case Card = 'card';
    case Netbanking = 'netbanking';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Upi->value => 'UPI',
            self::Card->value => 'Card',
            self::Netbanking->value => 'Netbanking',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
