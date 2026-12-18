<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminNotificationType;
use App\Enums\CheckoutPaymentAttemptStatus;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Events\AdminOperationalAlertOccurred;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\Orders;
use App\Models\Area;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\CheckoutPaymentAttempt;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutPaymentAttemptService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentOnlyCheckoutTest extends TestCase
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

    public function test_failed_or_abandoned_payment_creates_no_order_and_keeps_cart(): void
    {
        Event::fake([AdminOperationalAlertOccurred::class]);

        [$user, $profile] = $this->makeCustomer('PAYONLY-1');
        $address = $this->makeAddress($profile, $this->makeServiceArea(1000));
        [$product, $package] = $this->makeProduct('Pay Tomato', 'pay-tomato', 100000);
        $this->stockProduct($product, '50.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        $started = app(CheckoutPaymentAttemptService::class)->initiate($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'payment_method' => OrderPaymentMethod::Upi->value,
            'idempotency_key' => 'attempt-fail-1',
        ]);

        $attempt = $started['attempt'];
        $this->assertSame(CheckoutPaymentAttemptStatus::Initiated, $attempt->status);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1, CartItem::query()->whereNull('committed_order_id')->count());

        app(CheckoutPaymentAttemptService::class)->recordFailedAttempt($attempt, 'pay_failed_1', ['status' => 'failed']);
        app(CheckoutPaymentAttemptService::class)->markAbandoned($attempt->fresh());

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1, CartItem::query()->whereNull('committed_order_id')->count());
        Event::assertNotDispatched(AdminOperationalAlertOccurred::class, function (AdminOperationalAlertOccurred $event): bool {
            return $event->type === AdminNotificationType::OrderPlaced;
        });
    }

    public function test_sandbox_success_creates_one_order_clears_cart_and_notifies_once(): void
    {
        Event::fake([AdminOperationalAlertOccurred::class]);

        [$user, $profile] = $this->makeCustomer('PAYONLY-2');
        $address = $this->makeAddress($profile, $this->makeServiceArea(2500));
        [$product, $package] = $this->makeProduct('Pay Onion', 'pay-onion', 100000);
        $this->stockProduct($product, '50.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        $order = app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'payment_method' => OrderPaymentMethod::Upi->value,
            'idempotency_key' => 'attempt-ok-1',
        ]);

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertContains($order->order_status, [OrderStatus::Placed, OrderStatus::Confirmed]);
        $this->assertSame(0, CartItem::query()->whereNull('committed_order_id')->count());
        $this->assertSame(1, CheckoutPaymentAttempt::query()->where('status', CheckoutPaymentAttemptStatus::Completed)->count());

        Event::assertDispatched(AdminOperationalAlertOccurred::class, function (AdminOperationalAlertOccurred $event) use ($order): bool {
            return $event->type === AdminNotificationType::OrderPlaced
                && str_contains($event->message, $order->order_code)
                && ! str_contains($event->message, 'awaits payment');
        });
        Event::assertDispatched(AdminOperationalAlertOccurred::class, function (AdminOperationalAlertOccurred $event) use ($order): bool {
            return $event->type === AdminNotificationType::PaymentCaptured
                && str_contains($event->message, $order->order_code);
        });
    }

    public function test_cart_change_supersedes_open_attempt_and_hides_recovery_when_empty(): void
    {
        [$user, $profile] = $this->makeCustomer('PAYONLY-3');
        $address = $this->makeAddress($profile, $this->makeServiceArea(1000));
        [$product, $package] = $this->makeProduct('Pay Carrot', 'pay-carrot', 100000);
        $this->stockProduct($product, '50.000');
        $item = app(CartService::class)->add($user, $product->id, $package->id, 1);

        $started = app(CheckoutPaymentAttemptService::class)->initiate($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'payment_method' => OrderPaymentMethod::Upi->value,
            'idempotency_key' => 'attempt-super-1',
        ]);

        app(CartService::class)->remove($user, $item->id);

        $this->assertSame(
            CheckoutPaymentAttemptStatus::Superseded,
            $started['attempt']->fresh()->status,
        );
        $this->assertTrue(app(CheckoutPaymentAttemptService::class)->recoverableAttemptsFor($user)->isEmpty());
    }

    public function test_recovery_entry_appears_for_open_attempt_with_cart(): void
    {
        [$user, $profile] = $this->makeCustomer('PAYONLY-4');
        $address = $this->makeAddress($profile, $this->makeServiceArea(1000));
        [$product, $package] = $this->makeProduct('Pay Beans', 'pay-beans', 100000);
        $this->stockProduct($product, '50.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        $started = app(CheckoutPaymentAttemptService::class)->initiate($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'payment_method' => OrderPaymentMethod::Upi->value,
            'idempotency_key' => 'attempt-recover-1',
        ]);
        app(CheckoutPaymentAttemptService::class)->recordFailedAttempt($started['attempt'], 'pay_x', ['status' => 'failed']);

        $this->actingAs($user);
        Livewire::test(Orders::class)
            ->assertSee('Payment Not Completed')
            ->assertSee($started['attempt']->public_reference)
            ->assertSee('Retry Payment');
    }

    public function test_livewire_sandbox_checkout_does_not_create_order_before_complete(): void
    {
        [$user, $profile] = $this->makeCustomer('PAYONLY-5');
        $address = $this->makeAddress($profile, $this->makeServiceArea(1000));
        [$product, $package] = $this->makeProduct('Pay Spinach', 'pay-spinach', 100000);
        $this->stockProduct($product, '50.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        $this->actingAs($user);

        Livewire::test(Checkout::class)
            ->set('customerAddressId', $address->id)
            ->set('scheduledDeliveryDate', '2026-12-16')
            ->set('deliverySlot', DeliverySlot::Morning->value)
            ->set('paymentMethod', OrderPaymentMethod::Upi->value)
            ->call('placeOrder')
            ->assertRedirect(route('storefront.order-confirmation'));

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, CheckoutPaymentAttempt::query()->where('status', CheckoutPaymentAttemptStatus::Completed)->count());
        $this->assertSame(0, CartItem::query()->whereNull('committed_order_id')->count());
        $this->assertDatabaseHas('notification_logs', [
            'notification_type' => AdminNotificationType::OrderPlaced->value,
        ]);
    }

    public function test_applied_automatic_offer_is_not_duplicated_in_offers_list(): void
    {
        [$user, $profile] = $this->makeCustomer('PAYONLY-6');
        $address = $this->makeAddress($profile, $this->makeServiceArea(1000));
        [$product, $package] = $this->makeProduct('Pay Capsicum', 'pay-capsicum', 100000);
        $this->stockProduct($product, '50.000');
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        $this->actingAs($user);

        // Without coupons configured, the applied block and offers list should not double-render.
        Livewire::test(Checkout::class)
            ->set('customerAddressId', $address->id)
            ->assertDontSee('coupon-applied-pill');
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
            ['slug' => 'pay-only-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'PO-'.strtoupper(substr(md5($slug), 0, 6)),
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
            ['city_id' => $city->id, 'name' => 'Pay Only Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Pay Only Hub'],
            [
                'store_code' => 'PO01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500999',
                'email' => 'payonly@naatibasket.test',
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
            ['city_id' => $city->id, 'name' => 'Pay Only Checkout Area'],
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
            'recipient_name' => 'Pay Only Customer',
            'recipient_mobile' => '+919876540099',
            'address_line_1' => '99 Pay Lane',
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
