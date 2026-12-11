<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\CouponApplicationMode;
use App\Enums\CouponCooldownUnit;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Enums\CouponRedemptionStatus;
use App\Models\Coupon;
use App\Models\CouponCustomerDailyRedemption;
use App\Models\CouponRedemption;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Services\CouponAdminService;
use App\Services\CouponRedemptionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase10CouponRedemptionServiceTest extends TestCase
{
    use RefreshDatabase;

    private CouponRedemptionService $redemptions;

    private CouponAdminService $admin;

    private User $actor;

    private CustomerProfile $customer;

    private Coupon $coupon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);

        $this->redemptions = app(CouponRedemptionService::class);
        $this->admin = app(CouponAdminService::class);
        $this->actor = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->actingAs($this->actor);

        $custUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->customer = CustomerProfile::query()->create([
            'user_id' => $custUser->id,
            'customer_code' => 'CUST-'.uniqid(),
        ]);

        $this->coupon = $this->admin->create($this->actor, [
            'code' => 'SAVE50',
            'title' => 'Save 50',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 5000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'daily_per_customer_limit' => 1,
            'per_customer_limit' => 2,
            'global_redemption_limit' => 10,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_reserve_redeem_restore_updates_sticky_daily_bucket(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 22:30:00', 'Asia/Kolkata')->utc());

        $claim = $this->redemptions->reserve(
            $this->coupon,
            $this->customer,
            (string) Str::uuid(),
            $this->moneySnapshot(),
        );

        $this->assertSame(CouponRedemptionStatus::Pending, $claim->status);
        $this->assertSame('2026-06-15', $claim->bucket_date->toDateString());

        $daily = CouponCustomerDailyRedemption::query()
            ->where('coupon_id', $this->coupon->id)
            ->where('customer_profile_id', $this->customer->id)
            ->whereDate('bucket_date', '2026-06-15')
            ->firstOrFail();
        $this->assertSame(1, $daily->pending_count);
        $this->assertSame(0, $daily->redeemed_count);

        Carbon::setTestNow(Carbon::parse('2026-06-16 01:00:00', 'Asia/Kolkata')->utc());
        $redeemed = $this->redemptions->redeem($claim);
        $this->assertSame(CouponRedemptionStatus::Redeemed, $redeemed->status);
        $this->assertSame('2026-06-15', $redeemed->bucket_date->toDateString());

        $daily->refresh();
        $this->assertSame(0, $daily->pending_count);
        $this->assertSame(1, $daily->redeemed_count);

        $restored = $this->redemptions->restore($redeemed);
        $this->assertSame(CouponRedemptionStatus::Restored, $restored->status);
        $daily->refresh();
        $this->assertSame(0, $daily->redeemed_count);
    }

    public function test_daily_limit_blocks_second_pending_same_bucket(): void
    {
        Carbon::setTestNow('2026-06-15 10:00:00');

        $this->redemptions->reserve(
            $this->coupon,
            $this->customer,
            (string) Str::uuid(),
            $this->moneySnapshot(),
        );

        $this->expectException(ValidationException::class);

        $this->redemptions->reserve(
            $this->coupon,
            $this->customer,
            (string) Str::uuid(),
            $this->moneySnapshot(),
        );
    }

    public function test_expired_pending_is_released_inline_before_new_reserve(): void
    {
        Carbon::setTestNow('2026-06-15 10:00:00');

        $first = $this->redemptions->reserve(
            $this->coupon,
            $this->customer,
            (string) Str::uuid(),
            $this->moneySnapshot(),
        );

        Carbon::setTestNow('2026-06-15 10:31:00');

        $second = $this->redemptions->reserve(
            $this->coupon,
            $this->customer,
            (string) Str::uuid(),
            $this->moneySnapshot(),
        );

        $this->assertSame(CouponRedemptionStatus::Released, $first->fresh()->status);
        $this->assertSame(CouponRedemptionStatus::Pending, $second->status);
    }

    public function test_sweep_expired_releases_abandoned_claims(): void
    {
        Carbon::setTestNow('2026-06-15 10:00:00');

        $claim = $this->redemptions->reserve(
            $this->coupon,
            $this->customer,
            (string) Str::uuid(),
            $this->moneySnapshot(),
        );

        Carbon::setTestNow('2026-06-15 10:31:00');
        $exit = Artisan::call('coupons:sweep-expired');
        $this->assertSame(0, $exit);

        $this->assertSame(CouponRedemptionStatus::Released, $claim->fresh()->status);
        $daily = CouponCustomerDailyRedemption::query()
            ->where('coupon_id', $this->coupon->id)
            ->where('customer_profile_id', $this->customer->id)
            ->firstOrFail();
        $this->assertSame(0, $daily->pending_count);
    }

    public function test_idempotent_reserve_returns_same_row(): void
    {
        $key = (string) Str::uuid();
        $first = $this->redemptions->reserve($this->coupon, $this->customer, $key, $this->moneySnapshot());
        $second = $this->redemptions->reserve($this->coupon, $this->customer, $key, $this->moneySnapshot());

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, CouponRedemption::query()->count());
    }

    public function test_cooldown_blocks_after_redeem_until_elapsed(): void
    {
        $coupon = $this->admin->create($this->actor, [
            'code' => 'COOL1',
            'title' => 'Cooldown',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'cooldown_enabled' => true,
            'cooldown_value' => 60,
            'cooldown_unit' => CouponCooldownUnit::Minutes->value,
        ]);

        Carbon::setTestNow('2026-06-15 10:00:00');
        $claim = $this->redemptions->reserve($coupon, $this->customer, (string) Str::uuid(), $this->moneySnapshot());
        $this->redemptions->redeem($claim);

        $this->expectException(ValidationException::class);
        $this->redemptions->reserve($coupon, $this->customer, (string) Str::uuid(), $this->moneySnapshot());
    }

    public function test_restore_clears_cooldown_when_no_remaining_redeemed(): void
    {
        $coupon = $this->admin->create($this->actor, [
            'code' => 'COOL2',
            'title' => 'Cooldown restore',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'cooldown_enabled' => true,
            'cooldown_value' => 60,
            'cooldown_unit' => CouponCooldownUnit::Minutes->value,
        ]);

        Carbon::setTestNow('2026-06-15 10:00:00');
        $claim = $this->redemptions->reserve($coupon, $this->customer, (string) Str::uuid(), $this->moneySnapshot());
        $redeemed = $this->redemptions->redeem($claim);
        $this->redemptions->restore($redeemed);

        $again = $this->redemptions->reserve($coupon, $this->customer, (string) Str::uuid(), $this->moneySnapshot());
        $this->assertSame(CouponRedemptionStatus::Pending, $again->status);
    }

    /**
     * @return array{
     *     eligible_subtotal_paise: int,
     *     non_eligible_subtotal_paise: int,
     *     main_discount_paise: int,
     *     alternative_discount_paise: int,
     *     total_discount_paise: int
     * }
     */
    private function moneySnapshot(): array
    {
        return [
            'eligible_subtotal_paise' => 100000,
            'non_eligible_subtotal_paise' => 0,
            'main_discount_paise' => 5000,
            'alternative_discount_paise' => 0,
            'total_discount_paise' => 5000,
        ];
    }
}
