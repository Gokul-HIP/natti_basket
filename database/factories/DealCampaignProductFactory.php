<?php

namespace Database\Factories;

use App\Models\DealCampaign;
use App\Models\DealCampaignProduct;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DealCampaignProduct>
 */
class DealCampaignProductFactory extends Factory
{
    protected $model = DealCampaignProduct::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deal_campaign_id' => DealCampaign::factory(),
            'regular_price_paise' => 10000,
            'deal_price_paise' => 8000,
            'is_active' => true,
            'display_order' => 0,
            'active_product_guard' => null,
            'created_by' => User::factory(),
            'updated_by' => null,
        ];
    }

    public function forProduct(Product $product, ?int $dealPricePaise = null): static
    {
        $regular = (int) $product->selling_price_paise;

        return $this->state(fn (): array => [
            'product_id' => $product->id,
            'regular_price_paise' => $regular,
            'deal_price_paise' => $dealPricePaise ?? max(1, (int) floor($regular * 0.8)),
        ]);
    }

    public function forCampaign(DealCampaign $campaign): static
    {
        return $this->state(fn (): array => [
            'deal_campaign_id' => $campaign->id,
        ]);
    }

    public function guarded(): static
    {
        return $this->state(fn (): array => ['active_product_guard' => 1]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
            'active_product_guard' => null,
        ]);
    }
}
