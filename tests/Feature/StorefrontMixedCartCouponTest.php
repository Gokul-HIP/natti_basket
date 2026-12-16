<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CouponApplicationMode;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Enums\CouponRedemptionStatus;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Orders\Show as AdminOrderShow;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\Orders as StorefrontOrders;
use App\Models\Area;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CartWeeklyBasketLine;
use App\Models\Category;
use App\Models\City;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Models\WeeklyBasket;
use App\Services\CartService;
use App\Services\CouponAdminService;
use App\Services\CouponDiscountCalculator;
use App\Services\StorefrontCartPromotionService;
use App\Services\StorefrontCheckoutService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontMixedCartCouponTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_eligible_only_cart_applies_normal_percentage(): void
    {
        [$user] = $this->seedCustomer();
        [$onion, $onionPkg] = $this->makeProduct('Onion', 'mix-onion', 50000, 'mix-veg');
        $this->stock($onion);
        app(CartService::class)->add($user, $onion->id, $onionPkg->id, 1);

        $this->makePercentCoupon('ONION20', 2000, 500, [$onion->id]);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'ONION20');

        $this->assertSame(10000, $priced['coupon_discount_paise']);
        $this->assertSame(CouponDiscountCalculator::RATE_MODE_NORMAL, $priced['applied_rate_mode']);
        $this->assertSame(2000, $priced['applied_rate_bps']);
        $this->assertStringContainsString('20% discount on eligible products', (string) $priced['application_message']);
    }

    public function test_mixed_cart_applies_alternate_percentage_to_merchandise_base(): void
    {
        [$user] = $this->seedCustomer();
        [$onion, $onionPkg] = $this->makeProduct('Onion', 'mix-onion-2', 50000, 'mix-veg');
        [$tomato, $tomatoPkg] = $this->makeProduct('Tomato', 'mix-tomato-2', 30000, 'mix-fruit');
        $this->stock($onion);
        $this->stock($tomato);
        app(CartService::class)->add($user, $onion->id, $onionPkg->id, 1);
        app(CartService::class)->add($user, $tomato->id, $tomatoPkg->id, 1);

        $this->makePercentCoupon('ONION20B', 2000, 500, [$onion->id]);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'ONION20B');

        $this->assertSame(4000, $priced['coupon_discount_paise']);
        $this->assertSame(CouponDiscountCalculator::RATE_MODE_ALTERNATE, $priced['applied_rate_mode']);
        $this->assertSame(500, $priced['applied_rate_bps']);
        $this->assertTrue($priced['is_mixed_cart']);
        $this->assertStringContainsString('alternate 5%', (string) $priced['application_message']);
    }

    public function test_mixed_cart_does_not_apply_normal_rate_to_unrelated_products(): void
    {
        [$user] = $this->seedCustomer();
        [$onion, $onionPkg] = $this->makeProduct('Onion', 'mix-onion-3', 50000, 'mix-veg');
        [$tomato, $tomatoPkg] = $this->makeProduct('Tomato', 'mix-tomato-3', 30000, 'mix-fruit');
        $this->stock($onion);
        $this->stock($tomato);
        app(CartService::class)->add($user, $onion->id, $onionPkg->id, 1);
        app(CartService::class)->add($user, $tomato->id, $tomatoPkg->id, 1);

        $this->makePercentCoupon('ONION20C', 2000, 500, [$onion->id]);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'ONION20C');
        $calc = $priced['coupon_calculation'];

        $this->assertSame(0, (int) $calc['main_discount_paise']);
        $this->assertNotSame(16000, $priced['coupon_discount_paise']); // would be 20% of 800
        $this->assertSame(4000, $priced['coupon_discount_paise']);
    }

    public function test_no_eligible_products_rejects_coupon(): void
    {
        [$user] = $this->seedCustomer();
        [$tomato, $tomatoPkg] = $this->makeProduct('Tomato Only', 'mix-tomato-only', 60000, 'mix-fruit');
        $this->stock($tomato);
        app(CartService::class)->add($user, $tomato->id, $tomatoPkg->id, 2);

        [$onion] = $this->makeProduct('Onion Gate', 'mix-onion-gate', 50000, 'mix-veg');
        $this->makePercentCoupon('NEEDONION', 2000, 500, [$onion->id]);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->set('couponCodeInput', 'NEEDONION')
            ->call('applyCoupon')
            ->assertHasErrors(['couponCodeInput'])
            ->assertSee('eligible products');
    }

    public function test_without_alternate_mixed_cart_keeps_eligible_only_discount(): void
    {
        [$user] = $this->seedCustomer();
        [$onion, $onionPkg] = $this->makeProduct('Onion', 'mix-onion-4', 50000, 'mix-veg');
        [$tomato, $tomatoPkg] = $this->makeProduct('Tomato', 'mix-tomato-4', 30000, 'mix-fruit');
        $this->stock($onion);
        $this->stock($tomato);
        app(CartService::class)->add($user, $onion->id, $onionPkg->id, 1);
        app(CartService::class)->add($user, $tomato->id, $tomatoPkg->id, 1);

        $this->makePercentCoupon('ONION20D', 2000, null, [$onion->id]);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'ONION20D');
        $this->assertSame(10000, $priced['coupon_discount_paise']);
        $this->assertSame(CouponDiscountCalculator::RATE_MODE_NORMAL, $priced['applied_rate_mode']);
    }

    public function test_alternate_base_excludes_weekly_baskets_gifts_and_delivery(): void
    {
        [$user, $profile, $address] = $this->seedCustomer();
        // ₹700 + ₹500 = ₹1,200 package merchandise (above MOV after 5% alternate).
        [$onion, $onionPkg] = $this->makeProduct('Onion', 'mix-onion-5', 70000, 'mix-veg');
        [$tomato, $tomatoPkg] = $this->makeProduct('Tomato', 'mix-tomato-5', 50000, 'mix-fruit');
        $this->stock($onion);
        $this->stock($tomato);
        app(CartService::class)->add($user, $onion->id, $onionPkg->id, 1);
        app(CartService::class)->add($user, $tomato->id, $tomatoPkg->id, 1);

        $basket = WeeklyBasket::factory()->create([
            'name' => 'Mix Test Basket',
            'selling_price_paise' => 40000,
            'mrp_paise' => 45000,
            'is_active' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
        ]);

        $cart = Cart::query()->where('user_id', $user->id)->firstOrFail();
        CartWeeklyBasketLine::query()->create([
            'cart_id' => $cart->id,
            'weekly_basket_id' => $basket->id,
            'name_snapshot' => 'Test Basket',
            'quantity' => 1,
            'selling_price_paise_snapshot' => 40000,
            'mrp_paise_snapshot' => 45000,
            'components_snapshot' => [],
        ]);

        $this->makePercentCoupon('ONION20E', 2000, 500, [$onion->id]);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'ONION20E');
        // Basket ₹400 must not inflate alternate base; 5% of ₹1,200 packages = ₹60.
        $this->assertSame(6000, $priced['coupon_discount_paise']);
        $this->assertSame(120000, (int) $priced['coupon_calculation']['alternate_base_paise']);
        $this->assertSame(120000, $priced['package_subtotal_paise']);
        $this->assertSame(40000, $priced['basket_subtotal_paise']);
        $this->assertSame(160000, $priced['merchandise_subtotal_paise']);

        $order = app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-17',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => 'mix-basket-1',
            'coupon_code' => 'ONION20E',
        ]);

        $this->assertSame(6000, $order->coupon_discount_paise);
        $this->assertSame(2500, $order->delivery_charge_paise);
        $this->assertSame(
            $order->subtotal_paise - $order->coupon_discount_paise + $order->delivery_charge_paise,
            $order->payable_amount_paise,
        );
    }

    public function test_cart_switching_between_eligible_only_and_mixed_recalculates_rate(): void
    {
        [$user] = $this->seedCustomer();
        [$onion, $onionPkg] = $this->makeProduct('Onion', 'mix-onion-6', 50000, 'mix-veg');
        [$tomato, $tomatoPkg] = $this->makeProduct('Tomato', 'mix-tomato-6', 30000, 'mix-fruit');
        $this->stock($onion);
        $this->stock($tomato);
        $carts = app(CartService::class);
        $carts->add($user, $onion->id, $onionPkg->id, 1);

        $this->makePercentCoupon('ONION20F', 2000, 500, [$onion->id]);

        $eligibleOnly = app(StorefrontCartPromotionService::class)->priceForUser($user, 'ONION20F');
        $this->assertSame(10000, $eligibleOnly['coupon_discount_paise']);
        $this->assertSame(CouponDiscountCalculator::RATE_MODE_NORMAL, $eligibleOnly['applied_rate_mode']);

        $carts->add($user, $tomato->id, $tomatoPkg->id, 1);
        $mixed = app(StorefrontCartPromotionService::class)->priceForUser($user, 'ONION20F');
        $this->assertSame(4000, $mixed['coupon_discount_paise']);
        $this->assertSame(CouponDiscountCalculator::RATE_MODE_ALTERNATE, $mixed['applied_rate_mode']);

        $cart = Cart::query()->where('user_id', $user->id)->firstOrFail();
        CartItem::query()
            ->where('cart_id', $cart->id)
            ->where('product_id', $tomato->id)
            ->delete();

        $back = app(StorefrontCartPromotionService::class)->priceForUser($user, 'ONION20F');
        $this->assertSame(10000, $back['coupon_discount_paise']);
        $this->assertSame(CouponDiscountCalculator::RATE_MODE_NORMAL, $back['applied_rate_mode']);
    }

    public function test_removing_final_eligible_product_clears_discount_without_redemption(): void
    {
        [$user] = $this->seedCustomer();
        [$onion, $onionPkg] = $this->makeProduct('Onion', 'mix-onion-7', 50000, 'mix-veg');
        [$tomato, $tomatoPkg] = $this->makeProduct('Tomato', 'mix-tomato-7', 60000, 'mix-fruit');
        $this->stock($onion);
        $this->stock($tomato);
        $carts = app(CartService::class);
        $carts->add($user, $onion->id, $onionPkg->id, 1);
        $carts->add($user, $tomato->id, $tomatoPkg->id, 1);

        $this->makePercentCoupon('ONION20G', 2000, 500, [$onion->id]);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->set('couponCodeInput', 'ONION20G')
            ->call('applyCoupon')
            ->assertSet('appliedCouponCode', 'ONION20G');

        $cart = Cart::query()->where('user_id', $user->id)->firstOrFail();
        CartItem::query()
            ->where('cart_id', $cart->id)
            ->where('product_id', $onion->id)
            ->delete();

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'ONION20G');
        $this->assertSame(0, $priced['coupon_discount_paise']);
        $this->assertNull($priced['coupon']);
        $this->assertDatabaseCount('coupon_redemptions', 0);
    }

    public function test_placement_persists_alternate_rate_snapshot_and_order_visibility(): void
    {
        [$user, $profile, $address] = $this->seedCustomer();
        [$onion, $onionPkg] = $this->makeProduct('Onion', 'mix-onion-8', 70000, 'mix-veg');
        [$tomato, $tomatoPkg] = $this->makeProduct('Tomato', 'mix-tomato-8', 50000, 'mix-fruit');
        $this->stock($onion);
        $this->stock($tomato);
        app(CartService::class)->add($user, $onion->id, $onionPkg->id, 1);
        app(CartService::class)->add($user, $tomato->id, $tomatoPkg->id, 1);

        $coupon = $this->makePercentCoupon('ONION20H', 2000, 500, [$onion->id]);

        $order = app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-17',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => 'mix-place-1',
            'coupon_code' => 'ONION20H',
        ]);

        $this->assertSame(6000, $order->coupon_discount_paise);
        $this->assertSame('ONION20H', $order->applied_coupon_code_snapshot);
        $this->assertSame(CouponDiscountCalculator::RATE_MODE_ALTERNATE, $order->promotion_snapshot['applied_rate_mode'] ?? null);
        $this->assertSame(500, $order->promotion_snapshot['applied_rate_bps'] ?? null);
        $this->assertSame(120000, $order->promotion_snapshot['alternate_base_paise'] ?? null);
        $this->assertSame(1, $order->couponRedemptions()->count());
        $this->assertSame(CouponRedemptionStatus::Pending, $order->couponRedemptions()->first()->status);

        $coupon->update(['is_active' => false, 'discount_rate_bps' => 100, 'code' => 'CHANGED20']);

        Livewire::actingAs($user)
            ->test(StorefrontOrders::class, ['orderCode' => $order->order_code])
            ->assertSee('Coupon Discount')
            ->assertDontSee('ONION20H')
            ->assertDontSee('CHANGED20');

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        Livewire::actingAs($admin)
            ->test(AdminOrderShow::class, ['order' => $order])
            ->assertSee('ONION20H')
            ->assertSee('alternate 5%')
            ->assertSee('₹60.00');
    }

    public function test_storefront_master_toggle_still_disables_mixed_cart_coupons(): void
    {
        [$user] = $this->seedCustomer();
        [$onion, $onionPkg] = $this->makeProduct('Onion', 'mix-onion-9', 50000, 'mix-veg');
        [$tomato, $tomatoPkg] = $this->makeProduct('Tomato', 'mix-tomato-9', 30000, 'mix-fruit');
        $this->stock($onion);
        $this->stock($tomato);
        app(CartService::class)->add($user, $onion->id, $onionPkg->id, 1);
        app(CartService::class)->add($user, $tomato->id, $tomatoPkg->id, 1);
        $this->makePercentCoupon('ONION20I', 2000, 500, [$onion->id]);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        app(CouponAdminService::class)->updateStorefrontCouponsEnabled($admin, false);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'ONION20I');
        $this->assertSame(0, $priced['coupon_discount_paise']);
        $this->assertFalse($priced['storefront_coupons_enabled']);
    }

    public function test_alternate_percentage_cannot_exceed_normal_percentage(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $this->expectException(ValidationException::class);
        app(CouponAdminService::class)->create($admin, [
            'title' => 'Bad Alt',
            'code' => 'BADALT',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Percentage->value,
            'discount_rate_bps' => 1000,
            'alternative_discount_bps' => 2000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'is_active' => true,
        ]);
    }

    /**
     * @return array{0: User, 1: CustomerProfile, 2: CustomerAddress}
     */
    private function seedCustomer(): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create([
            'user_id' => $user->id,
            'customer_code' => 'CUST-MIX-'.strtoupper(substr(md5((string) microtime(true)), 0, 6)),
        ]);
        $serviceArea = $this->makeServiceArea(2500);
        $address = $this->makeAddress($profile, $serviceArea);

        return [$user, $profile, $address];
    }

    /**
     * @param  list<int>  $productIds
     */
    private function makePercentCoupon(string $code, int $rateBps, ?int $altBps, array $productIds): Coupon
    {
        $coupon = Coupon::factory()->create([
            'code' => $code,
            'title' => $code.' Title',
            'application_mode' => CouponApplicationMode::Manual,
            'discount_type' => CouponDiscountType::Percentage,
            'discount_value_paise' => null,
            'discount_rate_bps' => $rateBps,
            'alternative_discount_bps' => $altBps,
            'eligibility_scope' => CouponEligibilityScope::SelectedProducts,
            'is_active' => true,
        ]);
        $coupon->products()->sync($productIds);

        return $coupon->fresh(['products', 'categories']);
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, string $slug, int $sellPaise, string $categorySlug): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => $categorySlug],
            ['name' => $categorySlug, 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'MIX-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellPaise + 1000,
            'selling_price_paise' => $sellPaise,
            'is_active' => true,
            'short_description' => $name,
        ]);

        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellPaise,
            'actual_price_paise' => $sellPaise + 1000,
            'is_default' => true,
            'display_order' => 1,
        ]);

        return [$product, $package];
    }

    private function stock(Product $product): void
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Mix Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Mix Hub'],
            [
                'store_code' => 'MIX01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500777',
                'email' => 'mix-hub@naatibasket.test',
                'address' => 'Mix Rd',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ],
        );

        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => $product->id],
            ['quantity_on_hand' => '100.000', 'reserved_quantity' => '0.000', 'is_active' => true],
        );
    }

    private function makeServiceArea(int $deliveryChargePaise): ServiceArea
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Mix Checkout Area'],
            ['is_active' => true],
        );

        return ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '5604'.str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT),
            'delivery_charge_paise' => $deliveryChargePaise,
            'is_active' => true,
        ])->fresh(['area.city']);
    }

    private function makeAddress(CustomerProfile $profile, ServiceArea $serviceArea): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Mix Customer',
            'recipient_mobile' => '+919876540088',
            'address_line_1' => '88 Mix Lane',
            'city_id' => $serviceArea->area->city_id,
            'area_id' => $serviceArea->area_id,
            'service_area_id' => $serviceArea->id,
            'city' => $serviceArea->area->city->name,
            'area' => $serviceArea->area->name,
            'pincode' => $serviceArea->pincode,
            'is_default' => true,
            'is_active' => true,
        ]);
    }
}
