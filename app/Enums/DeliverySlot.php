<?php

namespace App\Enums;

enum DeliverySlot: string
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';
    case Evening = 'evening';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Morning->value => 'Morning',
            self::Afternoon->value => 'Afternoon',
            self::Evening->value => 'Evening',
        ];
    }

    /**
     * Storefront checkout options: value => label + window copy.
     *
     * @return list<array{value: string, label: string, window: string}>
     */
    public static function checkoutOptions(): array
    {
        return [
            [
                'value' => self::Morning->value,
                'label' => 'Morning',
                'window' => '7:00 AM – 10:00 AM',
            ],
            [
                'value' => self::Afternoon->value,
                'label' => 'Afternoon',
                'window' => '12:00 PM – 3:00 PM',
            ],
            [
                'value' => self::Evening->value,
                'label' => 'Evening',
                'window' => '4:00 PM – 7:00 PM',
            ],
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    public function window(): string
    {
        foreach (self::checkoutOptions() as $option) {
            if ($option['value'] === $this->value) {
                return $option['window'];
            }
        }

        return '';
    }
}
