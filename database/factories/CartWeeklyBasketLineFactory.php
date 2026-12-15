<?php

namespace Database\Factories;

use App\Models\Cart;
use App\Models\CartWeeklyBasketLine;
use App\Models\WeeklyBasket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CartWeeklyBasketLine>
 */
class CartWeeklyBasketLineFactory extends Factory
{
    protected $model = CartWeeklyBasketLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cart_id' => Cart::factory(),
            'weekly_basket_id' => WeeklyBasket::factory(),
            'quantity' => 1,
            'name_snapshot' => 'Family Naati Basket',
            'selling_price_paise_snapshot' => 39900,
            'mrp_paise_snapshot' => 47000,
            'components_snapshot' => [],
        ];
    }
}
