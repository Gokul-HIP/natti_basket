<?php

namespace App\Enums;

enum AccountStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Suspended = 'suspended';
    case PendingActivation = 'pending_activation';

    /**
     * Get all status values.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }

    /**
     * Get key => label options for select controls.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }

    /**
     * Human-readable display label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Inactive => 'Inactive',
            self::Suspended => 'Suspended',
            self::PendingActivation => 'Pending Activation',
        };
    }

    /**
     * Badge visual variant for admin UI pills.
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::Active => 'ready',
            self::Inactive => 'neutral',
            self::Suspended => 'danger',
            self::PendingActivation => 'preparing',
        };
    }

    /**
     * Whether this account status permits authentication.
     */
    public function canAuthenticate(): bool
    {
        return $this === self::Active;
    }
}
