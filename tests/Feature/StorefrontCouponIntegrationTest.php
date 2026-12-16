<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CouponApplicationMode;
use App\Enums\CouponEligibilityScope;
use App\Enums\CouponRedemptionStatus;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderPaymentMethod;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Coupons\Index as CouponsIndex;
use App\Livewire\Admin\Orders\Show as AdminOrderShow;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\Orders as StorefrontOrders;
use App\Models\Area;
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
use App\Services\CartService;
use App\Services\CouponAdminService;
use App\Services\OrderPaymentService;
use App\Services\StorefrontCartPromotionService;
use App\Services\StorefrontCheckoutService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontCouponIntegrationTest extends TestCase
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

    public function test_storefront_coupons_setting_defaults_enabled_and_can_be_toggled(): void
    {
        $service = app(CouponAdminService::class);
        $this->assertTrue($service->storefrontCouponsEnabled());

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $this->assertFalse($service->updateStorefrontCouponsEnabled($admin, false));
        $this->assertFalse($service->storefrontCouponsEnabled());
        $this->assertTrue($service->updateStorefrontCouponsEnabled($admin, true));
    }

    public function test_admin_coupon_settings_modal_persists_storefront_toggle(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        Livewire::actingAs($admin)
            ->test(CouponsIndex::class)
            ->call('openCouponSettings')
            ->set('storefrontCouponsEnabled', false)
            ->call('saveCouponSettings')
            ->assertHasNoErrors();

        $this->assertFalse(app(CouponAdminService::class)->storefrontCouponsEnabled());
    }

    public function test_eligible_automatic_offer_is_shown_but_not_auto_applied(): void
    {
        [$user] = $this->seedCheckoutCustomer();
        [$product, $package] = $this->makeProduct('Auto Carrot', 'cpn-carrot', 70000);
        $this->stockProduct($product, '100.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        Coupon::factory()->automatic()->fixed(20000)->create([
            'code' => 'NB-FRESH-AAA111',
            'title' => 'Auto Twenty',
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
            'is_active' => true,
            'priority' => 10,
        ]);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, null);
        $this->assertSame(0, $priced['coupon_discount_paise']);
        $this->assertNull($priced['coupon']);
        $this->assertCount(1, $priced['available_automatic_offers']);
        $this->assertSame('NB-FRESH-AAA111', $priced['available_automatic_offers'][0]['code']);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->assertSee('Auto Twenty')
            ->assertSee('Use')
            ->assertDontSee('Coupon Discount');
    }

    public function test_use_applies_automatic_offer_and_remove_clears_it(): void
    {
        [$user] = $this->seedCheckoutCustomer();
        [$product, $package] = $this->makeProduct('Use Spinach', 'cpn-use-spin', 80000);
        $this->stockProduct($product, '100.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        Coupon::factory()->automatic()->fixed(25000)->create([
            'code' => 'NB-FRESH-USE25',
            'title' => 'Harvest Twenty Five',
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->call('useAutomaticOffer', 'NB-FRESH-USE25')
            ->assertHasNoErrors()
            ->assertSet('appliedCouponCode', 'NB-FRESH-USE25')
            ->assertSee('Coupon Discount')
            ->call('removeCoupon')
            ->assertSet('appliedCouponCode', '')
            ->assertDontSee('Coupon Discount');
    }

    public function test_repeated_use_is_idempotent_and_does_not_reserve(): void
    {
        [$user] = $this->seedCheckoutCustomer();
        [$product, $package] = $this->makeProduct('Idem Tomato', 'cpn-idem', 60000);
        $this->stockProduct($product, '100.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        Coupon::factory()->automatic()->fixed(15000)->create([
            'code' => 'NB-FRESH-IDEM15',
            'title' => 'Idem Offer',
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
        ]);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->call('useAutomaticOffer', 'NB-FRESH-IDEM15')
            ->call('useAutomaticOffer', 'NB-FRESH-IDEM15')
            ->assertSet('appliedCouponCode', 'NB-FRESH-IDEM15')
            ->assertSee('Offer already applied');

        $this->assertDatabaseCount('coupon_redemptions', 0);
    }

    public function test_manual_coupon_applies_only_after_apply_and_rejects_invalid(): void
    {
        [$user, $profile, $address] = $this->seedCheckoutCustomer();
        [$product, $package] = $this->makeProduct('Coupon Tomato', 'cpn-tomato', 60000);
        $this->stockProduct($product, '100.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        $coupon = Coupon::factory()->fixed(15000)->create([
            'code' => 'SAVE150',
            'title' => 'Save One Fifty',
            'application_mode' => CouponApplicationMode::Manual,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->set('couponCodeInput', 'NOPE')
            ->call('applyCoupon')
            ->assertHasErrors(['couponCodeInput'])
            ->assertSet('appliedCouponCode', '')
            ->set('couponCodeInput', 'save150')
            ->call('applyCoupon')
            ->assertHasNoErrors()
            ->assertSet('appliedCouponCode', 'SAVE150')
            ->assertSee('Coupon Discount');

        $order = app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-17',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => 'cpn-place-1',
            'coupon_code' => 'SAVE150',
        ]);

        $this->assertSame(15000, $order->coupon_discount_paise);
        $this->assertSame('SAVE150', $order->applied_coupon_code_snapshot);
        $this->assertSame($coupon->id, $order->applied_coupon_id);

        $pending = $order->couponRedemptions()->first();
        $this->assertNotNull($pending);
        $this->assertSame(CouponRedemptionStatus::Pending, $pending->status);

        app(OrderPaymentService::class)->processOwnedCheckoutPayment(
            $user,
            $order,
            OrderPaymentMethod::Upi,
            'pay-cpn-place-1',
        );

        $this->assertSame(CouponRedemptionStatus::Redeemed, $pending->fresh()->status);
    }

    public function test_disabled_setting_hides_section_and_rejects_manual_and_automatic(): void
    {
        [$user] = $this->seedCheckoutCustomer();
        [$product, $package] = $this->makeProduct('Toggle Greens', 'cpn-greens', 55000);
        $this->stockProduct($product, '100.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        Coupon::factory()->fixed(10000)->create([
            'code' => 'KEEPME',
            'application_mode' => CouponApplicationMode::Manual,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
        ]);
        Coupon::factory()->automatic()->fixed(20000)->create([
            'code' => 'NB-FRESH-OFF20',
            'title' => 'Should Hide',
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
        ]);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        app(CouponAdminService::class)->updateStorefrontCouponsEnabled($admin, false);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'KEEPME');
        $this->assertSame(0, $priced['coupon_discount_paise']);
        $this->assertNull($priced['coupon']);
        $this->assertFalse($priced['storefront_coupons_enabled']);
        $this->assertSame([], $priced['available_automatic_offers']);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->assertDontSee('data-testid="checkout-coupon"', false)
            ->assertDontSee('Should Hide')
            ->set('couponCodeInput', 'KEEPME')
            ->call('applyCoupon')
            ->assertHasErrors(['couponCodeInput'])
            ->call('useAutomaticOffer', 'NB-FRESH-OFF20')
            ->assertHasErrors(['couponCodeInput']);
    }

    public function test_disabling_after_selection_prevents_coupon_on_new_order(): void
    {
        [$user, $profile, $address] = $this->seedCheckoutCustomer();
        [$product, $package] = $this->makeProduct('Disable Potato', 'cpn-disable', 60000);
        $this->stockProduct($product, '100.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        Coupon::factory()->fixed(12000)->create([
            'code' => 'LATEROFF',
            'application_mode' => CouponApplicationMode::Manual,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
        ]);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'LATEROFF');
        $this->assertSame(12000, $priced['coupon_discount_paise']);

        app(CouponAdminService::class)->updateStorefrontCouponsEnabled($admin, false);

        $order = app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-17',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => 'cpn-disabled-place-1',
            'coupon_code' => 'LATEROFF',
        ]);

        $this->assertSame(0, $order->coupon_discount_paise);
        $this->assertNull($order->applied_coupon_id);
        $this->assertNull($order->applied_coupon_code_snapshot);
        $this->assertSame(0, $order->couponRedemptions()->count());
    }

    public function test_existing_order_snapshot_survives_setting_disable(): void
    {
        [$user, $profile, $address] = $this->seedCheckoutCustomer();
        [$product, $package] = $this->makeProduct('Historic Beans', 'cpn-hist-beans', 60000);
        $this->stockProduct($product, '100.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        Coupon::factory()->fixed(12000)->create([
            'code' => 'HISTORIC12',
            'application_mode' => CouponApplicationMode::Manual,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
        ]);

        $order = app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-17',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => 'cpn-vis-1',
            'coupon_code' => 'HISTORIC12',
        ]);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        app(CouponAdminService::class)->updateStorefrontCouponsEnabled($admin, false);

        Coupon::query()->where('code', 'HISTORIC12')->update([
            'is_active' => false,
            'discount_value_paise' => 1,
            'code' => 'CHANGED99',
        ]);

        $this->assertSame(12000, $order->fresh()->coupon_discount_paise);
        $this->assertSame('HISTORIC12', $order->fresh()->applied_coupon_code_snapshot);

        Livewire::actingAs($user)
            ->test(StorefrontOrders::class, ['orderCode' => $order->order_code])
            ->assertSee('Coupon Discount')
            ->assertSeeHtml('data-testid="order-detail-coupon-icon"')
            ->assertSee('-₹120.00')
            ->assertDontSee('HISTORIC12')
            ->assertDontSee('CHANGED99')
            ->assertDontSee('coupon_redemptions')
            ->assertDontSee('applied_coupon_id');

        Livewire::actingAs($admin)
            ->test(AdminOrderShow::class, ['order' => $order])
            ->assertSee('HISTORIC12')
            ->assertSee('₹120.00');
    }

    public function test_customer_order_details_omit_coupon_row_when_discount_is_zero(): void
    {
        [$user, $profile, $address] = $this->seedCheckoutCustomer();
        [$product, $package] = $this->makeProduct('Plain Okra', 'cpn-plain-okra', 60000);
        $this->stockProduct($product, '100.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        $order = app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-17',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => 'cpn-vis-zero-1',
            'coupon_code' => null,
        ]);

        $this->assertSame(0, $order->coupon_discount_paise);

        Livewire::actingAs($user)
            ->test(StorefrontOrders::class, ['orderCode' => $order->order_code])
            ->assertDontSee('Coupon Discount')
            ->assertDontSeeHtml('data-testid="order-detail-coupon-icon"')
            ->assertDontSeeHtml('data-testid="order-detail-coupon-discount"');
    }

    public function test_higher_value_automatic_replaces_manual_when_explicitly_competing(): void
    {
        [$user] = $this->seedCheckoutCustomer();
        [$product, $package] = $this->makeProduct('Select Spinach', 'cpn-spinach', 80000);
        $this->stockProduct($product, '100.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        Coupon::factory()->fixed(10000)->create([
            'code' => 'MANUAL10',
            'application_mode' => CouponApplicationMode::Manual,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
            'priority' => 50,
        ]);
        Coupon::factory()->automatic()->fixed(25000)->create([
            'code' => 'NB-FRESH-BBB222',
            'application_mode' => CouponApplicationMode::Automatic,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
            'priority' => 90,
        ]);

        $replaced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'MANUAL10');
        $this->assertSame('NB-FRESH-BBB222', $replaced['coupon']?->code);
        $this->assertFalse($replaced['entered_coupon_applied']);

        Coupon::query()->where('code', 'NB-FRESH-BBB222')->update([
            'discount_value_paise' => 10000,
            'priority' => 80,
        ]);

        $tied = app(StorefrontCartPromotionService::class)->priceForUser($user, 'MANUAL10');
        $this->assertSame('MANUAL10', $tied['coupon']?->code);
        $this->assertTrue($tied['entered_coupon_applied']);
    }

    public function test_coupon_below_mov_blocks_placement(): void
    {
        [$user, $profile, $address] = $this->seedCheckoutCustomer();
        [$product, $package] = $this->makeProduct('Mov Potato', 'cpn-potato', 55000);
        $this->stockProduct($product, '100.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        Coupon::factory()->fixed(20000)->create([
            'code' => 'MOV20',
            'application_mode' => CouponApplicationMode::Manual,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
        ]);

        $this->expectException(ValidationException::class);
        app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-17',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => 'cpn-mov-1',
            'coupon_code' => 'MOV20',
        ]);
    }

    public function test_orders_list_does_not_expose_coupon_codes(): void
    {
        [$user, $profile, $address] = $this->seedCheckoutCustomer();
        [$product, $package] = $this->makeProduct('List Okra', 'cpn-okra', 60000);
        $this->stockProduct($product, '100.000');
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        Coupon::factory()->fixed(5000)->create([
            'code' => 'LISTONLY',
            'application_mode' => CouponApplicationMode::Manual,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
        ]);

        app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-17',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => 'cpn-list-1',
            'coupon_code' => 'LISTONLY',
        ]);

        Livewire::actingAs($user)
            ->test(StorefrontOrders::class)
            ->assertDontSee('LISTONLY');
    }

    /**
     * @return array{0: User, 1: CustomerProfile, 2: CustomerAddress}
     */
    private function seedCheckoutCustomer(): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create([
            'user_id' => $user->id,
            'customer_code' => 'CUST-CPN-'.strtoupper(substr(md5((string) microtime(true)), 0, 6)),
        ]);
        $serviceArea = $this->makeServiceArea(2500);
        $address = $this->makeAddress($profile, $serviceArea);

        return [$user, $profile, $address];
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, string $slug, int $sellPaise): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'cpn-greens'],
            ['name' => 'Coupon Greens', 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'CPN-'.strtoupper(substr(md5($slug), 0, 6)),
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

    private function stockProduct(Product $product, string $onHand): void
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Coupon Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Coupon Hub'],
            [
                'store_code' => 'CPN01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500999',
                'email' => 'coupon-hub@naatibasket.test',
                'address' => 'Test Rd',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ],
        );

        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => $product->id],
            ['quantity_on_hand' => $onHand, 'reserved_quantity' => '0.000', 'is_active' => true],
        );
    }

    private function makeServiceArea(int $deliveryChargePaise): ServiceArea
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $city->forceFill(['is_active' => true])->save();
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Coupon Checkout Area'],
            ['is_active' => true],
        );
        $area->forceFill(['is_active' => true])->save();

        return ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '5603'.str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT),
            'delivery_charge_paise' => $deliveryChargePaise,
            'is_active' => true,
        ])->fresh(['area.city']);
    }

    private function makeAddress(CustomerProfile $profile, ServiceArea $serviceArea): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Coupon Customer',
            'recipient_mobile' => '+919876540099',
            'address_line_1' => '99 Coupon Lane',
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
