<?php

namespace Database\Factories;

use App\Enums\CouponRedemptionStatus;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CouponRedemption>
 */
class CouponRedemptionFactory extends Factory
{
    protected $model = CouponRedemption::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $reservedAt = now();

        return [
            'coupon_id' => Coupon::factory(),
            'idempotency_key' => (string) Str::uuid(),
            'status' => CouponRedemptionStatus::Pending,
            'eligible_subtotal_paise' => 100000,
            'non_eligible_subtotal_paise' => 0,
            'main_discount_paise' => 10000,
            'alternative_discount_paise' => 0,
            'total_discount_paise' => 10000,
            'bucket_date' => $reservedAt->timezone('Asia/Kolkata')->toDateString(),
            'reserved_at' => $reservedAt,
            'expires_at' => $reservedAt->copy()->addMinutes(30),
            'redeemed_at' => null,
            'released_at' => null,
            'restored_at' => null,
            'release_reason' => null,
            'order_id' => null,
        ];
    }
}
