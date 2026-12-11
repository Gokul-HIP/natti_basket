<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\CouponApplicationMode;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Models\User;
use App\Services\CouponAdminService;
use App\Services\PromotionSelectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase10PromotionSelectionServiceTest extends TestCase
{
    use RefreshDatabase;

    private PromotionSelectionService $selection;

    private CouponAdminService $admin;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        $this->selection = app(PromotionSelectionService::class);
        $this->admin = app(CouponAdminService::class);
        $this->actor = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->actingAs($this->actor);
    }

    public function test_higher_benefit_automatic_replaces_manual(): void
    {
        $manual = $this->admin->create($this->actor, [
            'code' => 'MANUAL100',
            'title' => 'Manual 100',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 10000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);

        $automatic = $this->admin->create($this->actor, [
            'title' => 'Auto 200',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 20000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);

        $result = $this->selection->selectWinner(
            [['product_id' => 1, 'category_id' => 1, 'regular_line_subtotal_paise' => 100000, 'is_deal' => false]],
            $manual->fresh(['products', 'categories']),
            [$automatic->fresh(['products', 'categories'])],
        );

        $this->assertNotNull($result['winner']);
        $this->assertSame($automatic->id, $result['winner']->id);
        $this->assertSame(20000, $result['calculation']['total_discount_paise']);
    }

    public function test_equal_benefit_keeps_manual_before_priority(): void
    {
        $manual = $this->admin->create($this->actor, [
            'code' => 'MANUALEQ',
            'title' => 'Manual equal',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 15000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'priority' => 50,
        ]);

        $automatic = $this->admin->create($this->actor, [
            'title' => 'Auto equal',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 15000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'priority' => 1,
        ]);

        $result = $this->selection->selectWinner(
            [['product_id' => 1, 'category_id' => 1, 'regular_line_subtotal_paise' => 100000, 'is_deal' => false]],
            $manual->fresh(['products', 'categories']),
            [$automatic->fresh(['products', 'categories'])],
        );

        $this->assertSame($manual->id, $result['winner']->id);
        $this->assertSame('manual_equal_benefit', $result['explanation']['tie_break']);
    }

    public function test_automatic_tie_breaks_by_priority_then_id(): void
    {
        $lowPriority = $this->admin->create($this->actor, [
            'title' => 'Auto A',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 12000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'priority' => 10,
        ]);

        $highPriority = $this->admin->create($this->actor, [
            'title' => 'Auto B',
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 12000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'priority' => 1,
        ]);

        $result = $this->selection->selectWinner(
            [['product_id' => 1, 'category_id' => 1, 'regular_line_subtotal_paise' => 100000, 'is_deal' => false]],
            null,
            [
                $lowPriority->fresh(['products', 'categories']),
                $highPriority->fresh(['products', 'categories']),
            ],
        );

        $this->assertSame($highPriority->id, $result['winner']->id);
        $this->assertSame('priority_then_id', $result['explanation']['tie_break']);
    }
}
