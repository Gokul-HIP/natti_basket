<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderItemLineType;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\CartItem;
use App\Models\CartWeeklyBasketLine;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use App\Services\StorefrontCheckoutService;
use App\Services\WeeklyBasketService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StorefrontCheckoutPlacementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_place_order_snapshots_package_and_basket_and_commits_sources(): void
    {
        [$user, $profile] = $this->makeCustomer('CUST-S5-PLACE-1');
        $serviceArea = $this->makeServiceArea(2500);
        $address = $this->makeAddress($profile, $serviceArea);

        [$tomato, $tomatoPack] = $this->makeProduct('Place Tomato', 'place-tomato', 50000);
        $this->stockProduct($tomato, '50.000');
        app(CartService::class)->add($user, $tomato->id, $tomatoPack->id, 2);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);
        [$onion, $onionPack] = $this->makeProduct('Place Onion', 'place-onion', 20000);
        $this->stockProduct($onion, '50.000');
        $basket = app(WeeklyBasketService::class)->createBasket($admin, [
            'name' => 'Place Basket',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'mrp_paise' => 25000,
            'selling_price_paise' => 20000,
            'prices_manual' => true,
            'items' => [
                ['product_id' => $onion->id, 'product_package_id' => $onionPack->id, 'quantity' => 1],
            ],
        ]);
        app(WeeklyBasketService::class)->addToCart($user, $basket->id, 1);

        $order = app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'delivery_instructions' => 'Leave at gate',
            'idempotency_key' => 'place-key-1',
        ]);

        $this->assertSame('storefront', $order->source_channel);
        $this->assertSame(120000, $order->subtotal_paise);
        $this->assertSame(2500, $order->delivery_charge_paise);
        $this->assertSame(122500, $order->payable_amount_paise);
        $this->assertSame('Leave at gate', $order->delivery_instructions);
        $this->assertSame(DeliverySlot::Morning->value, $order->delivery_slot);
        $this->assertNull($order->delivery_instructions_snapshot);

        $packageLine = $order->items->firstWhere('line_type', OrderItemLineType::ProductPackage);
        $basketLine = $order->items->firstWhere('line_type', OrderItemLineType::WeeklyBasket);
        $this->assertNotNull($packageLine);
        $this->assertNotNull($basketLine);
        $this->assertSame($tomato->id, $packageLine->product_id);
        $this->assertSame($tomatoPack->id, $packageLine->product_package_id);
        $this->assertNotNull($packageLine->source_cart_item_id);
        $this->assertNull($basketLine->product_id);
        $this->assertSame(20000, $basketLine->selling_price_paise_snapshot);
        $this->assertSame(25000, $basketLine->mrp_paise_snapshot);
        $this->assertNotNull($basketLine->source_cart_weekly_basket_line_id);

        $this->assertSame(0, CartItem::query()->whereNull('committed_order_id')->where('cart_id', function ($q) use ($user): void {
            $q->select('id')->from('carts')->where('user_id', $user->id);
        })->count());
        $this->assertSame(1, CartItem::query()->where('committed_order_id', $order->id)->count());
        $this->assertSame(1, CartWeeklyBasketLine::query()->where('committed_order_id', $order->id)->count());
        $this->assertSame(0, app(CartService::class)->totalQuantityForUser($user));
    }

    public function test_idempotent_place_returns_same_order(): void
    {
        [$user, $profile] = $this->makeCustomer('CUST-S5-PLACE-IDEM');
        $serviceArea = $this->makeServiceArea(0);
        $address = $this->makeAddress($profile, $serviceArea);
        [$product, $package] = $this->makeProduct('Idem Tomato', 'idem-tomato', 100000);
        $this->stockProduct($product, '20.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        $service = app(StorefrontCheckoutService::class);
        $first = $service->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Afternoon->value,
            'idempotency_key' => 'same-key',
        ]);
        $second = $service->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-17',
            'delivery_slot' => DeliverySlot::Evening->value,
            'idempotency_key' => 'same-key',
        ]);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(DeliverySlot::Afternoon->value, $second->delivery_slot);
    }

    public function test_mov_boundary_and_delivery_excluded(): void
    {
        [$user, $profile] = $this->makeCustomer('CUST-S5-MOV');
        $serviceArea = $this->makeServiceArea(5000);
        $address = $this->makeAddress($profile, $serviceArea);
        [$product, $package] = $this->makeProduct('Mov Tomato', 'mov-tomato', 99900);
        $this->stockProduct($product, '20.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        try {
            app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
                'customer_address_id' => $address->id,
                'scheduled_delivery_date' => '2026-12-16',
                'delivery_slot' => DeliverySlot::Morning->value,
                'idempotency_key' => 'mov-fail',
            ]);
            $this->fail('Expected MOV validation failure.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cart', $exception->errors());
        }

        $package->forceFill(['selling_price_paise' => 100000])->save();
        $product->forceFill(['selling_price_paise' => 100000])->save();

        $order = app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => 'mov-ok',
        ]);

        $this->assertSame(100000, $order->subtotal_paise);
        $this->assertSame(5000, $order->delivery_charge_paise);
        $this->assertSame(105000, $order->payable_amount_paise);
    }

    public function test_rejects_today_delivery_date_and_invalid_slot(): void
    {
        [$user, $profile] = $this->makeCustomer('CUST-S5-DATE');
        $serviceArea = $this->makeServiceArea(0);
        $address = $this->makeAddress($profile, $serviceArea);
        [$product, $package] = $this->makeProduct('Date Tomato', 'date-tomato', 100000);
        $this->stockProduct($product, '20.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        $this->expectException(ValidationException::class);
        app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-15',
            'delivery_slot' => 'brunch',
            'idempotency_key' => 'bad-date',
        ]);
    }

    public function test_add_after_place_creates_uncommitted_twin(): void
    {
        [$user, $profile] = $this->makeCustomer('CUST-S5-TWIN-ADD');
        $serviceArea = $this->makeServiceArea(0);
        $address = $this->makeAddress($profile, $serviceArea);
        [$product, $package] = $this->makeProduct('Twin Add Tomato', 'twin-add-tomato', 100000);
        $this->stockProduct($product, '50.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        $order = app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => 'twin-add',
        ]);

        app(CartService::class)->add($user, $product->id, $package->id, 2);

        $this->assertSame(1, CartItem::query()->where('committed_order_id', $order->id)->count());
        $uncommitted = CartItem::query()->whereNull('committed_order_id')->first();
        $this->assertNotNull($uncommitted);
        $this->assertSame(2, (int) $uncommitted->quantity);
        $this->assertSame(2, app(CartService::class)->totalQuantityForUser($user));
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create([
            'user_id' => $user->id,
            'customer_code' => $code,
        ]);

        return [$user, $profile];
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, string $slug, int $sellPaise): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 's5-place-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'S5P-'.strtoupper(substr(md5($slug), 0, 6)),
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
            ['city_id' => $city->id, 'name' => 'S5 Place Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'S5 Place Hub'],
            [
                'store_code' => 'S5P01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500444',
                'email' => 's5place@naatibasket.test',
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
            ['city_id' => $city->id, 'name' => 'S5 Checkout Area'],
            ['is_active' => true],
        );
        $area->forceFill(['is_active' => true])->save();

        return ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '5602'.str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT),
            'delivery_charge_paise' => $deliveryChargePaise,
            'is_active' => true,
        ])->fresh(['area.city']);
    }

    private function makeAddress(CustomerProfile $profile, ServiceArea $serviceArea): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Checkout Customer',
            'recipient_mobile' => '+919876540010',
            'address_line_1' => '10 Checkout Lane',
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
