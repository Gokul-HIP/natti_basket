<?php

namespace Tests\Feature;

use App\Enums\CouponApplicationMode;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Models\Coupon;
use App\Services\CouponDiscountCalculator;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase10CouponDiscountCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private CouponDiscountCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        $this->calculator = app(CouponDiscountCalculator::class);
    }

    public function test_fixed_main_without_alternative_matches_proposal_example(): void
    {
        $coupon = $this->makeCoupon([
            'discount_type' => CouponDiscountType::Fixed,
            'discount_value_paise' => 50000,
            'alternative_discount_bps' => null,
            'eligibility_scope' => CouponEligibilityScope::SelectedProducts,
        ]);
        $coupon->setRelation('products', collect([(object) ['id' => 2]]));
        $coupon->setRelation('categories', collect());

        $result = $this->calculator->calculate($coupon, [
            ['product_id' => 1, 'category_id' => 1, 'regular_line_subtotal_paise' => 40000, 'is_deal' => true],
            ['product_id' => 2, 'category_id' => 1, 'regular_line_subtotal_paise' => 60000, 'is_deal' => false],
            ['product_id' => 3, 'category_id' => 1, 'regular_line_subtotal_paise' => 40000, 'is_deal' => false],
        ]);

        $this->assertSame(60000, $result['eligible_subtotal_paise']);
        $this->assertSame(50000, $result['main_discount_paise']);
        $this->assertSame(0, $result['alternative_discount_paise']);
        $this->assertSame(50000, $result['main_allocations'][2]);
        $this->assertSame(0, $result['alternative_allocations'][3] ?? 0);
    }

    public function test_fixed_main_capped_by_pool_with_alternative(): void
    {
        $coupon = $this->makeCoupon([
            'discount_type' => CouponDiscountType::Fixed,
            'discount_value_paise' => 50000,
            'alternative_discount_bps' => 5000,
            'eligibility_scope' => CouponEligibilityScope::SelectedProducts,
        ]);
        $coupon->setRelation('products', collect([(object) ['id' => 2]]));
        $coupon->setRelation('categories', collect());

        $result = $this->calculator->calculate($coupon, [
            ['product_id' => 2, 'category_id' => 1, 'regular_line_subtotal_paise' => 30000, 'is_deal' => false],
            ['product_id' => 3, 'category_id' => 1, 'regular_line_subtotal_paise' => 40000, 'is_deal' => false],
        ]);

        $this->assertSame(30000, $result['main_discount_paise']);
        $this->assertSame(15000, $result['alternative_discount_paise']);
        $this->assertSame(45000, $result['total_discount_paise']);
    }

    public function test_percentage_cap_and_alternative_from_realized_main(): void
    {
        $coupon = $this->makeCoupon([
            'discount_type' => CouponDiscountType::Percentage,
            'discount_value_paise' => null,
            'discount_rate_bps' => 2000,
            'max_discount_paise' => 50000,
            'alternative_discount_bps' => 2000,
            'eligibility_scope' => CouponEligibilityScope::SelectedProducts,
        ]);
        $coupon->setRelation('products', collect([(object) ['id' => 2]]));
        $coupon->setRelation('categories', collect());

        $result = $this->calculator->calculate($coupon, [
            ['product_id' => 2, 'category_id' => 1, 'regular_line_subtotal_paise' => 250000, 'is_deal' => false],
            ['product_id' => 3, 'category_id' => 1, 'regular_line_subtotal_paise' => 100000, 'is_deal' => false],
        ]);

        $this->assertSame(50000, $result['main_discount_paise']);
        $this->assertSame(10000, $result['alternative_discount_paise']);
    }

    public function test_deal_lines_excluded_from_both_pools(): void
    {
        $coupon = $this->makeCoupon([
            'discount_type' => CouponDiscountType::Fixed,
            'discount_value_paise' => 10000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
        ]);
        $coupon->setRelation('products', collect());
        $coupon->setRelation('categories', collect());

        $result = $this->calculator->calculate($coupon, [
            ['product_id' => 1, 'category_id' => 1, 'regular_line_subtotal_paise' => 40000, 'is_deal' => true],
        ]);

        $this->assertSame(0, $result['eligible_subtotal_paise']);
        $this->assertSame(0, $result['main_discount_paise']);
        $this->assertSame(0, $result['total_discount_paise']);
    }

    public function test_percentage_of_uses_half_up_bps_math(): void
    {
        $this->assertSame(1, Money::percentageOfPaise(1, 10000));
        $this->assertSame(2, Money::percentageOfPaise(3, 5000)); // 1.5 → 2
        $this->assertSame(2, Money::percentageOfPaise(15, 1000)); // 1.5 → 2
        $this->assertSame(1, Money::percentageOfPaise(14, 1000)); // 1.4 → 1
    }

    public function test_coupon_mov_uses_eligible_non_deal_subtotal(): void
    {
        $coupon = $this->makeCoupon([
            'discount_type' => CouponDiscountType::Fixed,
            'discount_value_paise' => 1000,
            'minimum_order_value_paise' => 50000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
        ]);
        $coupon->setRelation('products', collect());
        $coupon->setRelation('categories', collect());

        $fail = $this->calculator->calculate($coupon, [
            ['product_id' => 1, 'category_id' => 1, 'regular_line_subtotal_paise' => 40000, 'is_deal' => false],
        ]);
        $this->assertFalse($fail['passes_coupon_mov']);

        $pass = $this->calculator->calculate($coupon, [
            ['product_id' => 1, 'category_id' => 1, 'regular_line_subtotal_paise' => 50000, 'is_deal' => false],
        ]);
        $this->assertTrue($pass['passes_coupon_mov']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeCoupon(array $overrides): Coupon
    {
        $coupon = new Coupon(array_merge([
            'title' => 'Test',
            'application_mode' => CouponApplicationMode::Manual,
            'discount_type' => CouponDiscountType::Fixed,
            'discount_value_paise' => 1000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
            'is_active' => true,
            'priority' => 100,
            'cooldown_enabled' => false,
        ], $overrides));

        return $coupon;
    }
}
