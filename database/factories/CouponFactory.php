<?php

namespace Database\Factories;

use App\Enums\CouponApplicationMode;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    protected $model = Coupon::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('SAVE##??')),
            'title' => fake()->words(3, true),
            'description' => null,
            'application_mode' => CouponApplicationMode::Manual,
            'discount_type' => CouponDiscountType::Fixed,
            'discount_value_paise' => 50000,
            'discount_rate_bps' => null,
            'max_discount_paise' => null,
            'alternative_discount_bps' => null,
            'minimum_order_value_paise' => null,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
            'global_redemption_limit' => null,
            'per_customer_limit' => null,
            'daily_per_customer_limit' => null,
            'cooldown_enabled' => false,
            'cooldown_value' => null,
            'cooldown_unit' => null,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(7),
            'is_active' => true,
            'priority' => 100,
            'created_by' => User::factory(),
            'updated_by' => null,
        ];
    }

    public function automatic(): static
    {
        return $this->state(fn (): array => [
            'application_mode' => CouponApplicationMode::Automatic,
            'code' => null,
        ]);
    }

    public function percentage(int $rateBps, ?int $maxDiscountPaise = null): static
    {
        return $this->state(fn (): array => [
            'discount_type' => CouponDiscountType::Percentage,
            'discount_value_paise' => null,
            'discount_rate_bps' => $rateBps,
            'max_discount_paise' => $maxDiscountPaise,
        ]);
    }

    public function fixed(int $paise): static
    {
        return $this->state(fn (): array => [
            'discount_type' => CouponDiscountType::Fixed,
            'discount_value_paise' => $paise,
            'discount_rate_bps' => null,
        ]);
    }
}
