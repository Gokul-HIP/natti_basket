<?php

namespace App\Enums;

enum OrderReservationStatus: string
{
    case Unreserved = 'unreserved';
    case Reserved = 'reserved';
    case PartiallyResolved = 'partially_resolved';
    case Released = 'released';
    case Consumed = 'consumed';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Unreserved->value => 'Unreserved',
            self::Reserved->value => 'Reserved',
            self::PartiallyResolved->value => 'Partially Resolved',
            self::Released->value => 'Released',
            self::Consumed->value => 'Consumed',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Unreserved => 'neutral',
            self::Reserved => 'info',
            self::PartiallyResolved => 'warning',
            self::Released => 'neutral',
            self::Consumed => 'success',
        };
    }
}
