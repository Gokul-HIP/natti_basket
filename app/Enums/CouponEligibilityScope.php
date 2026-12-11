<?php

namespace App\Enums;

enum CouponEligibilityScope: string
{
    case AllProducts = 'all_products';
    case SelectedProducts = 'selected_products';
    case SelectedCategories = 'selected_categories';
    case Combined = 'combined';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::AllProducts->value => 'All products',
            self::SelectedProducts->value => 'Selected products',
            self::SelectedCategories->value => 'Selected categories',
            self::Combined->value => 'Combined (product or category)',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }
}
