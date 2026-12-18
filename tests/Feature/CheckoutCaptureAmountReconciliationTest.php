<?php

namespace Tests\Feature;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CheckoutPaymentAttemptStatus;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\CheckoutPaymentAttempt;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\InventoryReservation;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\DealCampaignService;
use App\Services\OrderRefundService;
use App\Services\SandboxPaymentGateway;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * The final server-calculated order payable amount must equal the verified captured amount before
 * an order can become paid; otherwise the order is voided, the cart restored and the capture refunded.
 */
class CheckoutCaptureAmountReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    /** @var object{refundCalls: int, failRefunds: int} */
    private object $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));

        $this->gateway = new class extends SandboxPaymentGateway
        {
            public int $refundCalls = 0;

            public int $failRefunds = 0;

            public function refundPayment($refund, $payment, string $idempotencyKey, array $options = []): array
            {
                $this->refundCalls++;
                if ($this->failRefunds > 0) {
                    $this->failRefunds--;
                    $options['simulate'] = 'failed';
                    $options['failure_reason'] = 'Gateway refused the refund.';
                }

                return parent::refundPayment($refund, $payment, $idempotencyKey, $options);
            }
        };
        $this->app->instance(PaymentGatewayInterface::class, $this->gateway);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_capture_matching_the_final_payable_amount_still_places_a_paid_order(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$product, $package] = $this->makeProduct('Cap Match Onion', 5000);
        $this->stock($product);
        $this->makeDeal($product, 4000, now()->subHour(), now()->addHours(2));
        app(CartService::class)->add($user, $product->id, $package->id, 30);

        $attempt = $this->initiate($user, $profile, 'cap-match');
        $this->assertSame(120000, (int) $attempt->amount_paise);

        $outcome = $this->capture($user, $attempt, 'pay_match_1', 120000);

        $this->assertSame('won', $outcome['outcome']);
        $order = $outcome['order'];
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(120000, (int) $order->payable_amount_paise);
        $this->assertSame(120000, (int) $order->payments()->firstOrFail()->captured_amount_paise);
        $this->assertSame(0, OrderRefund::query()->count());
        $this->assertSame(0, $this->gateway->refundCalls);
        $this->assertSame(CheckoutPaymentAttemptStatus::Completed, $attempt->fresh()->status);
    }

    public function test_deal_expiring_between_attempt_and_capture_voids_the_order_and_refunds_the_exact_capture(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$product, $package] = $this->makeProduct('Cap Expire Onion', 5000);
        $this->stock($product);
        $this->makeDeal($product, 4000, now()->subHour(), now()->addMinutes(10));
        app(CartService::class)->add($user, $product->id, $package->id, 30);

        $attempt = $this->initiate($user, $profile, 'cap-expire');
        $this->assertSame(120000, (int) $attempt->amount_paise);

        Carbon::setTestNow(Carbon::parse('2026-12-15 10:15:00', 'Asia/Kolkata'));
        $outcome = $this->capture($user, $attempt, 'pay_expire_1', 120000);

        // Final payable is now 150000 (regular price) while 120000 was captured.
        $this->assertSame('repriced', $outcome['outcome']);
        $this->assertNull($outcome['order']);
        $this->assertSame(0, Order::query()->where('payment_status', OrderPaymentStatus::Paid->value)->count());

        $order = Order::query()->firstOrFail();
        $this->assertSame(150000, (int) $order->payable_amount_paise);
        $this->assertSame(OrderStatus::Cancelled, $order->order_status);
        $this->assertSame(OrderPaymentStatus::Refunded, $order->payment_status);

        $payment = OrderPayment::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(120000, (int) $payment->captured_amount_paise);
        $this->assertSame(150000, (int) $payment->expected_amount_paise);

        $refund = OrderRefund::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(120000, (int) $refund->amount_paise);
        $this->assertSame(OrderRefundStatus::Processed, $refund->status);
        $this->assertSame('payment_mismatch', $refund->trigger_type);
        $this->assertSame(1, $this->gateway->refundCalls);

        $attempt->refresh();
        $this->assertSame(CheckoutPaymentAttemptStatus::Failed, $attempt->status);
        $this->assertSame(CheckoutPaymentAttemptService::FAILURE_PAYABLE_AMOUNT_CHANGED, $attempt->failure_code);
        $this->assertSame($order->id, $attempt->order_id);
    }

    public function test_regular_price_change_between_attempt_and_capture_is_refunded_not_marked_paid(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$product, $package] = $this->makeProduct('Cap Price Onion', 5000);
        $this->stock($product);
        app(CartService::class)->add($user, $product->id, $package->id, 30);

        $attempt = $this->initiate($user, $profile, 'cap-price');
        $this->assertSame(150000, (int) $attempt->amount_paise);

        $package->forceFill(['selling_price_paise' => 5500])->save();
        $outcome = $this->capture($user, $attempt, 'pay_price_1', 150000);

        $this->assertSame('repriced', $outcome['outcome']);
        $order = Order::query()->firstOrFail();
        $this->assertSame(165000, (int) $order->payable_amount_paise);
        $this->assertNotSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(150000, (int) OrderRefund::query()->firstOrFail()->amount_paise);
    }

    public function test_captured_amount_greater_than_final_payable_is_refunded_in_full(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$product, $package] = $this->makeProduct('Cap Higher Onion', 5000);
        $this->stock($product);
        app(CartService::class)->add($user, $product->id, $package->id, 30);

        $attempt = $this->initiate($user, $profile, 'cap-higher');
        $this->assertSame(150000, (int) $attempt->amount_paise);

        // A deal starts while the customer is paying: the final payable drops to 120000.
        $this->makeDeal($product, 4000, now()->addMinutes(5), now()->addHours(3));
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:10:00', 'Asia/Kolkata'));
        Artisan::call('deals:sweep-guards');

        $outcome = $this->capture($user, $attempt, 'pay_higher_1', 150000);

        $this->assertSame('repriced', $outcome['outcome']);
        $order = Order::query()->firstOrFail();
        $this->assertSame(120000, (int) $order->payable_amount_paise);
        $this->assertSame(150000, (int) OrderPayment::query()->firstOrFail()->captured_amount_paise);
        $this->assertSame(150000, (int) OrderRefund::query()->firstOrFail()->amount_paise);
        $this->assertSame(OrderPaymentStatus::Refunded, $order->fresh()->payment_status);
    }

    public function test_captured_amount_lower_than_final_payable_is_refunded_in_full(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$product, $package] = $this->makeProduct('Cap Lower Onion', 5000);
        $this->stock($product);
        $this->makeDeal($product, 4000, now()->subHour(), now()->addMinutes(10));
        app(CartService::class)->add($user, $product->id, $package->id, 30);
        $attempt = $this->initiate($user, $profile, 'cap-lower');

        Carbon::setTestNow(Carbon::parse('2026-12-15 10:30:00', 'Asia/Kolkata'));
        $outcome = $this->capture($user, $attempt, 'pay_lower_1', 120000);

        $this->assertSame('repriced', $outcome['outcome']);
        $order = Order::query()->firstOrFail();
        $this->assertGreaterThan(120000, (int) $order->payable_amount_paise);
        $this->assertSame(150000, (int) $order->payable_amount_paise);
        $this->assertSame(120000, (int) OrderRefund::query()->firstOrFail()->amount_paise);
    }

    public function test_failed_refund_remains_retryable_and_an_admin_retry_completes_it_without_a_second_order(): void
    {
        $this->gateway->failRefunds = 1;
        [$user, $profile] = $this->makeCustomer();
        [$product, $package] = $this->makeProduct('Cap Retry Onion', 5000);
        $this->stock($product);
        $this->makeDeal($product, 4000, now()->subHour(), now()->addMinutes(10));
        app(CartService::class)->add($user, $product->id, $package->id, 30);
        $attempt = $this->initiate($user, $profile, 'cap-retry');

        Carbon::setTestNow(Carbon::parse('2026-12-15 10:15:00', 'Asia/Kolkata'));
        $outcome = $this->capture($user, $attempt, 'pay_retry_1', 120000);

        $this->assertSame('repriced', $outcome['outcome']);
        $order = Order::query()->firstOrFail();
        $refund = OrderRefund::query()->firstOrFail();
        $this->assertSame(OrderRefundStatus::Failed, $refund->status);
        $this->assertSame('Gateway refused the refund.', $refund->failure_reason);
        $this->assertSame(1, (int) $refund->retry_count);
        $this->assertSame(120000, (int) $refund->amount_paise);
        // Money is still held: the order stays unpaid-for-fulfilment and flagged for reconciliation.
        $this->assertSame(OrderPaymentStatus::ReconciliationRequired, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->order_status);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::SuperAdmin->value);
        $retried = app(OrderRefundService::class)->approveAndProcessRefund($admin, $refund->fresh());

        $this->assertSame(OrderRefundStatus::Processed, $retried->status);
        $this->assertSame(2, (int) $retried->retry_count);
        $this->assertSame(2, $this->gateway->refundCalls);
        $this->assertSame(OrderPaymentStatus::Refunded, $order->fresh()->payment_status);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, OrderRefund::query()->count());
    }

    public function test_duplicate_capture_or_webhook_for_a_voided_capture_never_creates_a_second_refund(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$product, $package] = $this->makeProduct('Cap Dup Onion', 5000);
        $this->stock($product);
        $this->makeDeal($product, 4000, now()->subHour(), now()->addMinutes(10));
        app(CartService::class)->add($user, $product->id, $package->id, 30);
        $attempt = $this->initiate($user, $profile, 'cap-dup');

        Carbon::setTestNow(Carbon::parse('2026-12-15 10:15:00', 'Asia/Kolkata'));
        $first = $this->capture($user, $attempt, 'pay_dup_1', 120000);
        $second = $this->capture($user, $attempt->fresh(), 'pay_dup_1', 120000, 'webhook');
        $third = $this->capture($user, $attempt->fresh(), 'pay_dup_1', 120000, 'signature');

        $this->assertSame('repriced', $first['outcome']);
        $this->assertSame('repriced_duplicate', $second['outcome']);
        $this->assertSame('repriced_duplicate', $third['outcome']);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, OrderPayment::query()->count());
        $this->assertSame(1, OrderRefund::query()->count());
        $this->assertSame(1, $this->gateway->refundCalls);
        $this->assertSame(OrderRefundStatus::Processed, OrderRefund::query()->firstOrFail()->status);
    }

    public function test_cart_coupon_and_order_state_are_consistent_after_compensation(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$product, $package] = $this->makeProduct('Cap State Onion', 5000);
        $this->stock($product);
        $this->makeDeal($product, 4000, now()->subHour(), now()->addMinutes(10));
        app(CartService::class)->add($user, $product->id, $package->id, 30);
        $attempt = $this->initiate($user, $profile, 'cap-state');

        Carbon::setTestNow(Carbon::parse('2026-12-15 10:15:00', 'Asia/Kolkata'));
        $this->capture($user, $attempt, 'pay_state_1', 120000);

        $order = Order::query()->firstOrFail();
        $this->assertNotNull($order->cancelled_at);
        $this->assertSame(0, CartItem::query()->whereNotNull('committed_order_id')->count());
        $cartLine = CartItem::query()->whereNull('committed_order_id')->firstOrFail();
        $this->assertSame($package->id, (int) $cartLine->product_package_id);
        $this->assertSame(30, (int) $cartLine->quantity);
        $this->assertSame(0, InventoryReservation::query()->count());
        $this->assertSame(OrderPaymentRecordStatus::ReconciliationRequired, OrderPayment::query()->firstOrFail()->status);
        $this->assertSame(0, Order::query()->where('order_status', OrderStatus::Placed->value)->count());

        // The customer can immediately check out again at the current price.
        $retry = $this->initiate($user, $profile, 'cap-state-2');
        $this->assertSame(150000, (int) $retry->amount_paise);
        $second = $this->capture($user, $retry, 'pay_state_2', 150000);
        $this->assertSame('won', $second['outcome']);
        $this->assertSame(150000, (int) $second['order']->payable_amount_paise);
        $this->assertSame(OrderPaymentStatus::Paid, $second['order']->payment_status);
    }

    public function test_capture_that_differs_from_the_attempt_amount_is_still_rejected_before_any_order_exists(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$product, $package] = $this->makeProduct('Cap Attempt Onion', 5000);
        $this->stock($product);
        app(CartService::class)->add($user, $product->id, $package->id, 30);
        $attempt = $this->initiate($user, $profile, 'cap-attempt');

        $outcome = $this->capture($user, $attempt, 'pay_attempt_1', 149999);

        $this->assertSame('mismatch', $outcome['outcome']);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame('amount_mismatch', $attempt->fresh()->failure_code);
    }

    // ---------------------------------------------------------------------

    private function initiate(User $user, CustomerProfile $profile, string $key): CheckoutPaymentAttempt
    {
        $address = CustomerAddress::query()->where('customer_profile_id', $profile->id)->first() ?? $this->makeAddress($profile);

        return app(CheckoutPaymentAttemptService::class)->initiate($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'payment_method' => OrderPaymentMethod::Upi->value,
            'idempotency_key' => $key,
        ])['attempt'];
    }

    /**
     * @return array{outcome: string, order: ?Order}
     */
    private function capture(User $user, CheckoutPaymentAttempt $attempt, string $paymentId, int $capturedPaise, string $via = 'signature'): array
    {
        return app(CheckoutPaymentAttemptService::class)->acceptVerifiedCapture(
            $user,
            $attempt,
            $paymentId,
            $capturedPaise,
            'INR',
            ['id' => $paymentId, 'status' => 'captured'],
            $via,
        );
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(): array
    {
        $this->sequence++;
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create(['user_id' => $user->id, 'customer_code' => 'CUST-CAP-'.$this->sequence]);

        return [$user, $profile];
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, int $sellPaise): array
    {
        $this->sequence++;
        $category = Category::query()->firstOrCreate(
            ['slug' => 'cap-veg'],
            ['name' => 'Cap Veg', 'is_active' => true, 'display_order' => 1, 'depth' => 0],
        );
        $slug = str($name)->slug()->toString().'-'.$this->sequence;
        $product = Product::create([
            'category_id' => $category->id, 'name' => $name, 'slug' => $slug,
            'sku' => 'CAP-'.strtoupper(substr(md5($slug), 0, 8)), 'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram, 'actual_price_paise' => $sellPaise + 1000,
            'selling_price_paise' => $sellPaise, 'is_active' => true, 'short_description' => $name,
        ]);
        $package = ProductPackage::create([
            'product_id' => $product->id, 'quantity' => 1, 'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellPaise, 'actual_price_paise' => $sellPaise + 1000, 'is_default' => true, 'display_order' => 1,
        ]);

        return [$product, $package];
    }

    private function stock(Product $product): void
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Cap Area'], ['is_active' => true]);
        $store = LocalStore::query()->firstOrCreate(['name' => 'Cap Hub'], [
            'store_code' => 'CAP001', 'contact_person' => 'Lead', 'mobile_number' => '9876500777',
            'email' => 'caphub@naatibasket.test', 'address' => 'Test Rd', 'city_id' => $city->id, 'area_id' => $area->id, 'is_active' => true,
        ]);
        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => $product->id],
            ['quantity_on_hand' => '500.000', 'reserved_quantity' => '0.000', 'is_active' => true],
        );
    }

    private function makeDeal(Product $product, int $dealPaise, \DateTimeInterface $startsAt, \DateTimeInterface $endsAt): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);

        app(DealCampaignService::class)->createCampaign($admin, [
            'title' => 'Deal '.$product->name,
            'starts_at' => $startsAt->format('Y-m-d H:i:s'),
            'ends_at' => $endsAt->format('Y-m-d H:i:s'),
            'products' => [['product_id' => $product->id, 'deal_price_paise' => $dealPaise]],
        ]);
    }

    private function makeAddress(CustomerProfile $profile): CustomerAddress
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $city->forceFill(['is_active' => true])->save();
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Cap Checkout Area'], ['is_active' => true]);
        $area->forceFill(['is_active' => true])->save();
        $serviceArea = ServiceArea::query()->firstOrCreate(
            ['area_id' => $area->id, 'pincode' => '560444'],
            ['delivery_charge_paise' => 0, 'is_active' => true],
        );

        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id, 'address_type' => AddressType::Home, 'recipient_name' => 'Capture Customer',
            'recipient_mobile' => '+919876540013', 'address_line_1' => '1 Capture Lane', 'city_id' => $city->id, 'area_id' => $area->id,
            'service_area_id' => $serviceArea->id, 'city' => $city->name, 'area' => $area->name, 'pincode' => $serviceArea->pincode,
            'is_default' => true, 'is_active' => true,
        ]);
    }
}
