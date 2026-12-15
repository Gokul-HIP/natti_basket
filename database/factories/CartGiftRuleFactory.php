<?php

namespace Database\Factories;

use App\Models\CartGiftRule;
use App\Models\Product;
use App\Models\ProductPackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CartGiftRule>
 */
class CartGiftRuleFactory extends Factory
{
    protected $model = CartGiftRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Gift Rule',
            'display_name' => 'Free Gift',
            'threshold_paise' => 10000,
            'product_id' => Product::factory(),
            'product_package_id' => ProductPackage::factory(),
            'is_active' => true,
            'display_order' => 0,
        ];
    }
}
