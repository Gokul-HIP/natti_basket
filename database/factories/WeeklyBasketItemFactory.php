<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\WeeklyBasket;
use App\Models\WeeklyBasketItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeeklyBasketItem>
 */
class WeeklyBasketItemFactory extends Factory
{
    protected $model = WeeklyBasketItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'weekly_basket_id' => WeeklyBasket::factory(),
            'product_id' => Product::factory(),
            'product_package_id' => ProductPackage::factory(),
            'quantity' => 1,
            'display_order' => 0,
        ];
    }
}
