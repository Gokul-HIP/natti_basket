<?php

namespace App\Enums;

enum CartGiftClaimStatus: string
{
    case Claimed = 'claimed';
    case Ineligible = 'ineligible';

    public function label(): string
    {
        return match ($this) {
            self::Claimed => 'Claimed',
            self::Ineligible => 'Ineligible',
        };
    }

    public function isEligible(): bool
    {
        return $this === self::Claimed;
    }
}
