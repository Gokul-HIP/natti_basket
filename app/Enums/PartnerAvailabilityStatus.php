<?php

namespace App\Enums;

enum PartnerAvailabilityStatus: string
{
    case Available = 'available';
    case Unavailable = 'unavailable';
    case OnLeave = 'on_leave';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Available->value => 'Available',
            self::Unavailable->value => 'Unavailable',
            self::OnLeave->value => 'On Leave',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Unavailable => 'neutral',
            self::OnLeave => 'warning',
        };
    }
}
