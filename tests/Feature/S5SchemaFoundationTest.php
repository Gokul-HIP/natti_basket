<?php

namespace Tests\Feature;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\OrderItemLineType;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\OrderService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class S5SchemaFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_phpunit_forces_sandbox_payment_gateway_independently_of_dotenv(): void
    {
        $this->assertSame('sandbox', config('payment.gateway'));
        $this->assertTrue(app(PaymentGatewayInterface::class)->isSandbox());
    }

    public function test_s5_schema_columns_and_generated_uniques_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('order_items', [
            'line_type',
            'product_package_id',
            'weekly_basket_id',
            'cart_gift_rule_id',
            'package_label_snapshot',
            'package_quantity_milli_snapshot',
            'mrp_paise_snapshot',
            'selling_price_paise_snapshot',
            'components_snapshot',
            'source_cart_item_id',
            'source_cart_weekly_basket_line_id',
            'source_cart_gift_claim_id',
        ]));

        $this->assertTrue(Schema::hasColumns('cart_items', ['committed_order_id', 'uncommitted_guard']));
        $this->assertTrue(Schema::hasColumns('cart_weekly_basket_lines', ['committed_order_id', 'uncommitted_guard']));
        $this->assertTrue(Schema::hasColumns('cart_gift_claims', ['committed_order_id', 'uncommitted_guard']));
        $this->assertTrue(Schema::hasTable('razorpay_payments'));
        $this->assertTrue(Schema::hasTable('invoices'));
        $this->assertTrue(Schema::hasColumns('order_payment_events', [
            'processing_status',
            'razorpay_payment_id',
            'processed_at',
            'gateway_event_key',
        ]));
        $this->assertTrue(Schema::hasColumn('orders', 'placement_idempotency_key'));
    }

    public function test_admin_order_items_backfill_as_legacy_product_and_remain_readable(): void
    {
        $admin = $this->makeAdmin();
        [$customerUser, $profile] = $this->makeCustomer('CUST-S5-LEGACY');
        $serviceArea = $this->makeServiceArea(0);
        $address = $this->makeAddress($profile, $serviceArea);
        [$product] = $this->makeProduct('Legacy Tomato', 'legacy-tomato', 50000);

        $order = app(OrderService::class)->createManualOrder($admin, [
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $address->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => '2'],
            ],
            'delivery_charge_paise' => 0,
            'discount_paise' => 0,
        ]);

        $item = $order->items()->firstOrFail();
        $this->assertSame(OrderItemLineType::LegacyProduct, $item->line_type);
        $this->assertSame($product->id, $item->product_id);
        $this->assertNull($item->product_package_id);
        $this->assertSame('2.000', (string) $item->quantity);
    }

    public function test_committed_and_uncommitted_cart_twins_are_allowed(): void
    {
        [$user, $profile] = $this->makeCustomer('CUST-S5-CART-TWIN');
        [$product, $package] = $this->makeProduct('Twin Tomato', 'twin-tomato', 5000);
        $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);
        $serviceArea = $this->makeServiceArea(0);
        $address = $this->makeAddress($profile, $serviceArea);

        $order = Order::query()->create([
            'order_code' => 'NB-ORD-S5TWIN',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $address->id,
            'service_area_id' => $serviceArea->id,
            'delivery_address_snapshot' => ['label' => 'home'],
            'order_status' => 'pending_payment',
            'payment_status' => 'unpaid',
            'reservation_status' => 'unreserved',
            'delivery_status' => 'unassigned',
            'subtotal_paise' => 100000,
            'discount_paise' => 0,
            'delivery_charge_paise' => 0,
            'payable_amount_paise' => 100000,
            'currency' => 'INR',
            'source_channel' => 'storefront',
        ]);

        CartItem::query()->create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'quantity' => 1,
            'committed_order_id' => $order->id,
        ]);

        CartItem::query()->create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'quantity' => 2,
            'committed_order_id' => null,
        ]);

        $this->assertSame(2, CartItem::query()->where('cart_id', $cart->id)->count());
        $this->assertSame(1, CartItem::query()->where('cart_id', $cart->id)->whereNull('committed_order_id')->count());

        $this->expectException(UniqueConstraintViolationException::class);
        CartItem::query()->create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'quantity' => 3,
            'committed_order_id' => null,
        ]);
    }

    public function test_weekly_basket_order_line_allows_null_product_id(): void
    {
        [$user, $profile] = $this->makeCustomer('CUST-S5-BASKET-LINE');
        $serviceArea = $this->makeServiceArea(0);
        $address = $this->makeAddress($profile, $serviceArea);
        $order = Order::query()->create([
            'order_code' => 'NB-ORD-S5BASK',
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $address->id,
            'service_area_id' => $serviceArea->id,
            'delivery_address_snapshot' => ['label' => 'home'],
            'order_status' => 'pending_payment',
            'payment_status' => 'unpaid',
            'reservation_status' => 'unreserved',
            'delivery_status' => 'unassigned',
            'subtotal_paise' => 39900,
            'discount_paise' => 0,
            'delivery_charge_paise' => 0,
            'payable_amount_paise' => 39900,
            'currency' => 'INR',
            'source_channel' => 'storefront',
        ]);

        $item = OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::WeeklyBasket,
            'product_id' => null,
            'product_name_snapshot' => 'Family Basket',
            'unit_quantity_snapshot' => null,
            'unit_of_measure_snapshot' => null,
            'unit_price_paise' => 39900,
            'mrp_paise_snapshot' => 47000,
            'selling_price_paise_snapshot' => 39900,
            'quantity' => '1.000',
            'line_subtotal_paise' => 39900,
            'components_snapshot' => [],
        ]);

        $this->assertNull($item->fresh()->product_id);
        $this->assertSame(OrderItemLineType::WeeklyBasket, $item->fresh()->line_type);
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        return $admin;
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
            ['slug' => 's5-schema-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'S5-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellPaise + 500,
            'selling_price_paise' => $sellPaise,
            'is_active' => true,
        ]);

        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellPaise,
            'actual_price_paise' => $sellPaise + 500,
            'is_default' => true,
            'display_order' => 1,
        ]);

        return [$product, $package];
    }

    private function makeServiceArea(int $deliveryChargePaise): ServiceArea
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'S5 Schema Area'],
            ['is_active' => true],
        );

        return ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '5601'.str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT),
            'delivery_charge_paise' => $deliveryChargePaise,
            'is_active' => true,
        ])->fresh(['area.city']);
    }

    private function makeAddress(CustomerProfile $profile, ServiceArea $serviceArea): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => 'home',
            'recipient_name' => 'Schema Customer',
            'recipient_mobile' => '+919876540001',
            'address_line_1' => '1 Schema Lane',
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
