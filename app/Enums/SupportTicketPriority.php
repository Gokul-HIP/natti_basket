<?php

namespace App\Enums;

enum SupportTicketPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Low->value => 'Low',
            self::Normal->value => 'Normal',
            self::High->value => 'High',
            self::Urgent->value => 'Urgent',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    public function badgeColor(): string
    {
        return $this->badgeVariant();
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Low => 'neutral',
            self::Normal => 'new',
            self::High => 'warning',
            self::Urgent => 'danger',
        };
    }

    public function sortWeight(): int
    {
        return match ($this) {
            self::Urgent => 40,
            self::High => 30,
            self::Normal => 20,
            self::Low => 10,
        };
    }
}
