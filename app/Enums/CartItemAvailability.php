<?php

namespace App\Enums;

enum CartItemAvailability: string
{
    case Available = 'available';
    case OutOfStock = 'out_of_stock';
    case ProductUnavailable = 'product_unavailable';
    case PackageUnavailable = 'package_unavailable';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::OutOfStock => 'Out of Stock',
            self::ProductUnavailable => 'Product Unavailable',
            self::PackageUnavailable => 'Package Unavailable',
        };
    }

    public function explanation(): string
    {
        return match ($this) {
            self::Available => 'Ready to purchase.',
            self::OutOfStock => 'This product currently has no available stock.',
            self::ProductUnavailable => 'This product is disabled, unpublished, or no longer sold.',
            self::PackageUnavailable => 'The selected package is no longer available for this product.',
        };
    }

    public function isPurchasable(): bool
    {
        return $this === self::Available;
    }
}
