<?php

namespace App\Enums;

enum CustomerNoteCategory: string
{
    case General = 'general';
    case Operational = 'operational';
    case AddressVerification = 'address_verification';
    case Support = 'support';
    case Billing = 'billing';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $cat): string => $cat->value, self::cases());
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $cat) {
            $options[$cat->value] = $cat->label();
        }

        return $options;
    }

    public function label(): string
    {
        return match ($this) {
            self::General => 'General History',
            self::Operational => 'Operational Note',
            self::AddressVerification => 'Address Verification',
            self::Support => 'Support Context',
            self::Billing => 'Billing / Payment Note',
        };
    }
}
