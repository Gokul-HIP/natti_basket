<?php

namespace App\Support;

final class Money
{
    public const BPS_SCALE = 10_000;

    /**
     * round_half_up(base_paise * rate_bps / 10_000)
     */
    public static function percentageOfPaise(int $basePaise, int $rateBps): int
    {
        if ($basePaise <= 0 || $rateBps <= 0) {
            return 0;
        }

        return intdiv(($basePaise * $rateBps) + 5_000, self::BPS_SCALE);
    }

    /**
     * round_half_up(qty_milli * unit_price_paise / 1000)
     */
    public static function lineSubtotalPaise(int $qtyMilli, int $unitPricePaise): int
    {
        if ($qtyMilli <= 0 || $unitPricePaise <= 0) {
            return 0;
        }

        return intdiv(($qtyMilli * $unitPricePaise) + 500, QuantityScale::SCALE);
    }
}
