<?php

namespace App\Enums;

enum OrderItemLineType: string
{
    case LegacyProduct = 'legacy_product';
    case ProductPackage = 'product_package';
    case WeeklyBasket = 'weekly_basket';
    case FreeGift = 'free_gift';

    public function isStorefront(): bool
    {
        return in_array($this, [
            self::ProductPackage,
            self::WeeklyBasket,
            self::FreeGift,
        ], true);
    }

    public function usesLegacyUomQuantity(): bool
    {
        return $this === self::LegacyProduct;
    }
}
