<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CouponApplicationMode;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Enums\CouponRedemptionStatus;
use App\Enums\CustomerRole;
use App\Enums\OrderPaymentMethod;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CouponRedemption;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\CouponAdminService;
use App\Services\DealCampaignService;
use App\Services\InventoryService;
use App\Services\LocalStoreService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderPaymentService;
use App\Services\OrderRefundService;
use App\Services\OrderService;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase10OrderPromotionIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CustomerProfile $customer;

    private CustomerAddress $address;

    private Product $dealProduct;

    private Product $couponProduct;

    private mixed $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);
        $this->admin->givePermissionTo(['refunds.approve', 'refunds.create', 'refunds.view']);
        $this->actingAs($this->admin);

        $city = City::query()->create(['name' => 'Bengaluru', 'state' => 'KA', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'Indiranagar', 'is_active' => true]);
        $serviceArea = ServiceArea::query()->create([
            'city_id' => $city->id,
            'area_id' => $area->id,
            'name' => 'Indiranagar Zone',
            'pincode' => '560038',
            'is_active' => true,
            'is_serviceable' => true,
        ]);

        $this->store = app(LocalStoreService::class)->create($this->admin, [
            'name' => 'Store Promo',
            'contact_person' => 'Manager',
            'mobile_number' => '9876543299',
            'address' => '100 Market St',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
            'auto_assign_enabled' => true,
        ], [$serviceArea->id]);

        $custUser = User::factory()->create(['account_status' => AccountStatus::Active]);
        $custUser->assignRole(CustomerRole::Customer->value);
        $this->customer = CustomerProfile::query()->create([
            'user_id' => $custUser->id,
            'customer_code' => 'CUST-'.uniqid(),
        ]);
        $this->address = CustomerAddress::query()->create([
            'customer_profile_id' => $this->customer->id,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'label' => 'Home',
            'recipient_name' => 'Ravi',
            'recipient_mobile' => '9876543210',
            'address_line_1' => '100 Feet Road',
            'pincode' => '560038',
            'is_default' => true,
        ]);

        $cat = Category::query()->create(['name' => 'Promo', 'slug' => 'promo-'.uniqid(), 'is_active' => true]);
        $this->dealProduct = Product::query()->create([
            'category_id' => $cat->id,
            'name' => 'Deal Mango',
            'slug' => 'deal-mango-'.uniqid(),
            'sku' => 'DEAL-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 45000,
            'selling_price_paise' => 40000,
            'is_active' => true,
        ]);
        $this->couponProduct = Product::query()->create([
            'category_id' => $cat->id,
            'name' => 'Eligible B',
            'slug' => 'eligible-b-'.uniqid(),
            'sku' => 'CPN-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 70000,
            'selling_price_paise' => 60000,
            'is_active' => true,
        ]);

        $inv = app(InventoryService::class);
        $inv->adjustStock($this->admin, $this->store, $this->dealProduct, 'opening_stock', '20', 'Initial');
        $inv->adjustStock($this->admin, $this->store, $this->couponProduct, 'opening_stock', '20', 'Initial');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_order_create_applies_deal_and_reserves_coupon_then_payment_redeems(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');

        app(DealCampaignService::class)->createCampaign($this->admin, [
            'title' => 'Mango deal',
            'starts_at' => '2026-06-15 10:00:00',
            'ends_at' => '2026-06-15 18:00:00',
            'products' => [
                ['product_id' => $this->dealProduct->id, 'deal_price_paise' => 30000],
            ],
        ]);

        $coupon = app(CouponAdminService::class)->create($this->admin, [
            'code' => 'SAVE100',
            'title' => 'Save 100',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 10000,
            'eligibility_scope' => CouponEligibilityScope::SelectedProducts->value,
            'product_ids' => [$this->couponProduct->id],
        ]);

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->store->id,
            'coupon_code' => $coupon->code,
            'items' => [
                ['product_id' => $this->dealProduct->id, 'quantity' => '1'],
                ['product_id' => $this->couponProduct->id, 'quantity' => '2'],
            ],
        ]);

        // Regular: 40000 + 120000 = 160000; deal -10000; coupon -10000 → payable 140000
        $this->assertSame(160000, $order->subtotal_paise);
        $this->assertSame(10000, $order->deal_discount_paise);
        $this->assertSame(10000, $order->main_coupon_discount_paise);
        $this->assertSame(20000, $order->discount_paise);
        $this->assertSame(140000, $order->payable_amount_paise);

        $dealItem = $order->items->firstWhere('product_id', $this->dealProduct->id);
        $couponItem = $order->items->firstWhere('product_id', $this->couponProduct->id);
        $this->assertSame(30000, $dealItem->deal_unit_price_paise);
        $this->assertSame(0, $dealItem->main_coupon_discount_paise);
        $this->assertSame(10000, $couponItem->main_coupon_discount_paise);

        $claim = CouponRedemption::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(CouponRedemptionStatus::Pending, $claim->status);

        app(OrderPaymentService::class)->processPayment($this->admin, $order->fresh(), OrderPaymentMethod::Upi, 'pay-promo-'.uniqid());

        $this->assertSame(CouponRedemptionStatus::Redeemed, $claim->fresh()->status);
    }

    public function test_cancel_before_payment_releases_pending_coupon_claim(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');

        $coupon = app(CouponAdminService::class)->create($this->admin, [
            'code' => 'RELEASE1',
            'title' => 'Release me',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 5000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->store->id,
            'coupon_code' => $coupon->code,
            'items' => [
                ['product_id' => $this->couponProduct->id, 'quantity' => '2'],
            ],
        ]);

        $claim = CouponRedemption::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(CouponRedemptionStatus::Pending, $claim->status);

        app(OrderFulfillmentService::class)->cancelOrder($this->admin, $order->fresh(), 'Customer changed mind');

        $this->assertSame(CouponRedemptionStatus::Released, $claim->fresh()->status);
    }

    public function test_partial_refund_keeps_coupon_redeemed_full_refund_restores_once(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');

        $coupon = app(CouponAdminService::class)->create($this->admin, [
            'code' => 'RESTORE1',
            'title' => 'Restore once',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 5000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'cooldown_enabled' => true,
            'cooldown_value' => 60,
            'cooldown_unit' => 'minutes',
        ]);

        $order = app(OrderService::class)->createManualOrder($this->admin, [
            'customer_profile_id' => $this->customer->id,
            'customer_address_id' => $this->address->id,
            'assigned_store_id' => $this->store->id,
            'coupon_code' => $coupon->code,
            'items' => [
                ['product_id' => $this->couponProduct->id, 'quantity' => '2'],
            ],
        ]);

        app(OrderPaymentService::class)->processPayment(
            $this->admin,
            $order->fresh(),
            OrderPaymentMethod::Upi,
            'pay-restore-'.uniqid(),
        );

        $claim = CouponRedemption::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(CouponRedemptionStatus::Redeemed, $claim->status);

        $refunds = app(OrderRefundService::class);
        $captured = (int) $order->fresh()->payments()->where('status', 'paid')->value('captured_amount_paise');

        $partial = $refunds->requestRefund(
            $this->admin,
            $order->fresh(),
            10000,
            'Partial keep coupon',
            'manual',
            'partial-keep-coupon-'.uniqid(),
        );
        $refunds->approveAndProcessRefund($this->admin, $partial->fresh());

        $this->assertSame(CouponRedemptionStatus::Redeemed, $claim->fresh()->status);

        $remainder = $refunds->requestRefund(
            $this->admin,
            $order->fresh(),
            $captured - 10000,
            'Full remainder',
            'manual',
            'full-restore-coupon-'.uniqid(),
        );
        $refunds->approveAndProcessRefund($this->admin, $remainder->fresh());

        $this->assertSame(CouponRedemptionStatus::Restored, $claim->fresh()->status);
        $this->assertSame(1, CouponRedemption::query()
            ->where('order_id', $order->id)
            ->where('status', CouponRedemptionStatus::Restored->value)
            ->count());

        // Re-processing the already-processed full refund must not create another restored claim.
        $refunds->approveAndProcessRefund($this->admin, $remainder->fresh());
        $this->assertSame(1, CouponRedemption::query()
            ->where('order_id', $order->id)
            ->where('status', CouponRedemptionStatus::Restored->value)
            ->count());
    }
}
