<?php

namespace Database\Factories;

use App\Models\WeeklyBasket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeeklyBasket>
 */
class WeeklyBasketFactory extends Factory
{
    protected $model = WeeklyBasket::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sell = 39900;
        $mrp = 47000;

        return [
            'name' => 'Family Naati Basket',
            'description' => '12+ daily essentials including tomatoes, onions, and leafy greens.',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(7),
            'is_active' => true,
            'display_order' => 0,
            'calculated_mrp_paise' => $mrp,
            'calculated_selling_paise' => $sell,
            'mrp_paise' => $mrp,
            'selling_price_paise' => $sell,
            'prices_manual' => false,
        ];
    }
}
