<?php

namespace App\Enums;

enum ReferralStatus: string
{
    case Pending = 'pending';
    case Qualified = 'qualified';
    case Rewarded = 'rewarded';
    case Reversed = 'reversed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Qualified => 'Qualified',
            self::Rewarded => 'Rewarded',
            self::Reversed => 'Reversed',
            self::Rejected => 'Rejected',
        };
    }

    /**
     * The admin badge variant for this status.
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Qualified => 'new',
            self::Rewarded => 'success',
            self::Reversed => 'danger',
            self::Rejected => 'neutral',
        };
    }

    /**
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
}
