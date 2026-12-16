<?php

namespace Tests\Feature;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\InventoryReservationStatus;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\RazorpayPaymentStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\InventoryReservation;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderPaymentEvent;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\RazorpayPayment;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderFulfillmentService;
use App\Services\RazorpayPaymentGateway;
use App\Services\StorefrontCheckoutService;
use App\Services\StorefrontPaymentService;
use Database\Seeders\RoleSeeder;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RazorpayPaymentTest extends TestCase
{
    use RefreshDatabase;

    private int $remoteOrders = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));
        config([
            'payment.gateway' => 'razorpay',
            'payment.razorpay.key_id' => 'rzp_test_key',
            'payment.razorpay.key_secret' => 'test_secret_value',
            'payment.razorpay.webhook_secret' => 'whsec_test_value',
            'payment.razorpay.base_url' => 'https://razorpay.test/v1',
        ]);
        $this->app->forgetInstance(PaymentGatewayInterface::class);
    }

    public function test_payment_and_webhook_signatures_reject_invalid_values_without_storing_events(): void
    {
        $gateway = app(RazorpayPaymentGateway::class);
        $valid = hash_hmac('sha256', 'order_a|pay_a', 'test_secret_value');

        $this->assertTrue($gateway->verifyPaymentSignature('order_a', 'pay_a', $valid));
        $this->assertFalse($gateway->verifyPaymentSignature('order_a', 'pay_a', 'not-the-signature'));
        $this->assertSame('rzp_test_key', $gateway->publishableKeyId());

        $response = $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => 'bad-signature',
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_bad',
        ], '{"event":"payment.captured"}');

        $response->assertStatus(400);
        $this->assertSame(0, OrderPaymentEvent::query()->count());
    }

    public function test_browser_signature_uses_the_fetched_payment_amount(): void
    {
        [$user] = $this->makeCustomer('S5-RZP-1');
        $order = $this->placePricedOrder($user, 100000);
        $payable = (int) $order->payable_amount_paise;
        $razorpayOrderId = '';

        Http::fake(function (Request $request) use (&$razorpayOrderId, $payable): PromiseInterface {
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/orders')) {
                $this->remoteOrders++;
                $razorpayOrderId = 'order_sig_'.$this->remoteOrders;

                return Http::response([
                    'id' => $razorpayOrderId,
                    'amount' => (int) $request['amount'],
                    'currency' => 'INR',
                ]);
            }

            $paymentId = basename((string) parse_url($request->url(), PHP_URL_PATH));
            $amount = $paymentId === 'pay_wrong_amount' ? 1 : $payable;

            return Http::response([
                'id' => $paymentId,
                'order_id' => $razorpayOrderId,
                'amount' => $amount,
                'currency' => 'INR',
                'status' => 'captured',
            ]);
        });

        $started = app(StorefrontPaymentService::class)->initiate($user, $order, OrderPaymentMethod::Upi, 'pay-sig-1');
        $attempt = $started['attempt'];
        $this->assertSame('rzp_test_key', $started['key_id']);
        $this->assertStringNotContainsString('test_secret_value', (string) json_encode($attempt->gateway_response_snapshot));

        $wrongSignature = hash_hmac('sha256', $attempt->razorpay_order_id.'|pay_wrong_amount', 'test_secret_value');
        try {
            app(StorefrontPaymentService::class)->confirmSignature($user, $order, $attempt->razorpay_order_id, 'pay_wrong_amount', 'bad');
            $this->fail('An invalid signature was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $mismatch = app(StorefrontPaymentService::class)->confirmSignature(
            $user,
            $order->fresh(),
            $attempt->razorpay_order_id,
            'pay_wrong_amount',
            $wrongSignature,
        );
        $this->assertSame('mismatch', $mismatch);
        $this->assertNotSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertFalse((bool) $attempt->fresh()->is_winning_capture);

        $paymentId = 'pay_right_amount';
        $signature = hash_hmac('sha256', $attempt->razorpay_order_id.'|'.$paymentId, 'test_secret_value');
        $won = app(StorefrontPaymentService::class)->confirmSignature(
            $user,
            $order->fresh(),
            $attempt->razorpay_order_id,
            $paymentId,
            $signature,
        );

        $this->assertSame('won', $won);
        $this->assertSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame($payable, (int) OrderPayment::query()->where('order_id', $order->id)->where('status', OrderPaymentRecordStatus::Paid)->value('captured_amount_paise'));
        $this->assertTrue((bool) $attempt->fresh()->is_winning_capture);
    }

    public function test_first_webhook_capture_wins_and_a_repeat_event_is_idempotent(): void
    {
        [$user] = $this->makeCustomer('S5-RZP-2');
        $admin = $this->makeSuperAdmin();
        [$product] = $this->stockedProduct('s5-rzp-beans', 100000);
        $order = $this->placePricedOrder($user, 100000, $product);
        $store = LocalStore::query()->where('name', 'S5 Place Hub')->firstOrFail();
        $order->update([
            'assigned_store_id' => $store->id,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'store_assignment_mode' => 'manual',
        ]);
        $this->fakeRazorpay();

        $first = app(StorefrontPaymentService::class)->initiate($user, $order, OrderPaymentMethod::Upi, 'pay-hook-1');
        $second = app(StorefrontPaymentService::class)->initiate($user, $order->fresh(), OrderPaymentMethod::Card, 'pay-hook-2');
        $payable = (int) $order->payable_amount_paise;

        $captured = $this->postWebhook('evt_capture_1', 'payment.captured', $first['attempt']->razorpay_order_id, 'pay_winner', $payable, 'captured');
        $captured->assertOk();
        $captured->assertJson(['status' => 'won']);

        $order->refresh();
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
        $this->assertSame(1, InventoryReservation::query()->where('reference_type', Order::class)->where('reference_id', $order->id)->where('status', InventoryReservationStatus::Active)->count());
        $this->assertSame(0, CartItem::query()->where('committed_order_id', $order->id)->count());
        $this->assertSame(1, RazorpayPayment::query()->where('order_id', $order->id)->where('is_winning_capture', true)->count());
        $this->assertSame(1, OrderPayment::query()->where('order_id', $order->id)->where('status', OrderPaymentRecordStatus::Paid)->count());

        $event = OrderPaymentEvent::query()->where('gateway_event_id', 'evt_capture_1')->firstOrFail();
        $encoded = (string) json_encode($event->raw_payload);
        $this->assertStringNotContainsString('test_secret_value', $encoded);
        $this->assertStringNotContainsString('whsec_test_value', $encoded);

        $duplicate = $this->postWebhook('evt_capture_1', 'payment.captured', $first['attempt']->razorpay_order_id, 'pay_winner', $payable, 'captured');
        $duplicate->assertOk();
        $duplicate->assertJson(['status' => 'duplicate']);
        $this->assertSame(1, OrderPaymentEvent::query()->where('gateway_event_id', 'evt_capture_1')->count());
        $this->assertSame(1, InventoryReservation::query()->where('reference_id', $order->id)->where('status', InventoryReservationStatus::Active)->count());

        $loser = $this->postWebhook('evt_capture_2', 'payment.captured', $second['attempt']->razorpay_order_id, 'pay_loser', $payable, 'captured');
        $loser->assertOk();
        $loser->assertJson(['status' => 'superseded']);

        $secondAttempt = $second['attempt']->fresh();
        $this->assertFalse((bool) $secondAttempt->is_winning_capture);
        $this->assertContains($secondAttempt->refund_status, ['refund_requested', 'pending_reconciliation']);
        $this->assertSame(2, RazorpayPayment::query()->where('order_id', $order->id)->count());
        $this->assertSame(1, RazorpayPayment::query()->where('order_id', $order->id)->where('is_winning_capture', true)->count());
        $this->assertSame(1, OrderPayment::query()->where('order_id', $order->id)->where('status', OrderPaymentRecordStatus::Paid)->count());
        $this->assertSame(1, InventoryReservation::query()->where('reference_id', $order->id)->where('status', InventoryReservationStatus::Active)->count());
        $this->assertSame($admin->id > 0, true);
    }

    public function test_failed_webhook_does_not_block_a_later_capture_or_undo_a_winner(): void
    {
        [$user] = $this->makeCustomer('S5-RZP-3');
        $order = $this->placePricedOrder($user, 100000);
        $this->fakeRazorpay();
        $started = app(StorefrontPaymentService::class)->initiate($user, $order, OrderPaymentMethod::Netbanking, 'pay-fail-1');
        $payable = (int) $order->payable_amount_paise;
        $razorpayOrderId = $started['attempt']->razorpay_order_id;

        $failed = $this->postWebhook('evt_fail_1', 'payment.failed', $razorpayOrderId, 'pay_failed', $payable, 'failed');
        $failed->assertOk();
        $failed->assertJson(['status' => 'failed']);
        $this->assertSame(OrderPaymentStatus::Failed, $order->fresh()->payment_status);
        $this->assertFalse((bool) $started['attempt']->fresh()->is_winning_capture);

        $captured = $this->postWebhook('evt_late_capture', 'payment.captured', $razorpayOrderId, 'pay_late', $payable, 'captured');
        $captured->assertOk();
        $captured->assertJson(['status' => 'won']);
        $this->assertSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertTrue((bool) $started['attempt']->fresh()->is_winning_capture);

        $after = $this->postWebhook('evt_fail_2', 'payment.failed', $razorpayOrderId, 'pay_after', $payable, 'failed');
        $after->assertOk();
        $after->assertJson(['status' => 'ignored']);
        $this->assertSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::Placed, $order->fresh()->order_status);
        $this->assertTrue((bool) $started['attempt']->fresh()->is_winning_capture);
    }

    public function test_capture_after_cancel_does_not_restamp_the_cart_or_reserve_stock(): void
    {
        [$user] = $this->makeCustomer('S5-RZP-4');
        $admin = $this->makeSuperAdmin();
        $order = $this->placePricedOrder($user, 100000);
        $this->fakeRazorpay();
        $started = app(StorefrontPaymentService::class)->initiate($user, $order, OrderPaymentMethod::Upi, 'pay-cancel-1');
        $this->assertSame(1, CartItem::query()->where('committed_order_id', $order->id)->count());

        app(OrderFulfillmentService::class)->cancelOrder($admin, $order, 'Unpaid checkout abandoned');
        $released = CartItem::query()->where('product_id', $order->items()->value('product_id'))->firstOrFail();
        $this->assertNull($released->committed_order_id);

        $response = $this->postWebhook(
            'evt_after_cancel',
            'payment.captured',
            $started['attempt']->razorpay_order_id,
            'pay_after_cancel',
            (int) $order->payable_amount_paise,
            'captured',
        );
        $response->assertOk();
        $response->assertJson(['status' => 'cancelled']);

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->order_status);
        $this->assertNull($released->fresh()->committed_order_id);
        $this->assertSame(0, CartItem::query()->where('committed_order_id', $order->id)->count());
        $this->assertFalse((bool) $started['attempt']->fresh()->is_winning_capture);
        $this->assertContains($started['attempt']->fresh()->refund_status, ['refund_requested', 'pending_reconciliation']);
        $this->assertSame(0, InventoryReservation::query()->where('reference_id', $order->id)->where('status', InventoryReservationStatus::Active)->count());
    }

    public function test_second_payment_id_on_winning_attempt_is_refunded_once_without_changing_winner(): void
    {
        [$user] = $this->makeCustomer('S5-RZP-6');
        $admin = $this->makeSuperAdmin();
        [$product] = $this->stockedProduct('s5-rzp-orphan', 100000);
        $order = $this->placePricedOrder($user, 100000, $product);
        $store = LocalStore::query()->where('name', 'S5 Place Hub')->firstOrFail();
        $order->update([
            'assigned_store_id' => $store->id,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'store_assignment_mode' => 'manual',
        ]);
        $this->fakeRazorpay();

        $started = app(StorefrontPaymentService::class)->initiate($user, $order, OrderPaymentMethod::Upi, 'pay-orphan-1');
        $payable = (int) $order->payable_amount_paise;
        $razorpayOrderId = (string) $started['attempt']->razorpay_order_id;

        $winner = $this->postWebhook('evt_orphan_win', 'payment.captured', $razorpayOrderId, 'pay_first', $payable, 'captured');
        $winner->assertOk();
        $winner->assertJson(['status' => 'won']);

        $attempt = $started['attempt']->fresh();
        $this->assertTrue((bool) $attempt->is_winning_capture);
        $this->assertSame('pay_first', $attempt->razorpay_payment_id);
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->order_status);
        $this->assertSame(1, InventoryReservation::query()->where('reference_id', $order->id)->where('status', InventoryReservationStatus::Active)->count());

        $orphan = $this->postWebhook('evt_orphan_second', 'payment.captured', $razorpayOrderId, 'pay_second', $payable, 'captured');
        $orphan->assertOk();
        $orphan->assertJson(['status' => 'superseded']);

        $attempt = $attempt->fresh();
        $this->assertTrue((bool) $attempt->is_winning_capture);
        $this->assertSame('pay_first', $attempt->razorpay_payment_id);
        $orphans = $attempt->gateway_response_snapshot['orphan_captures'] ?? [];
        $this->assertArrayHasKey('pay_second', $orphans);
        $this->assertSame('refund_requested', $orphans['pay_second']['refund_status']);
        $this->assertSame('rfnd_test', $orphans['pay_second']['gateway_refund_id']);
        $this->assertSame(1, OrderPayment::query()->where('order_id', $order->id)->where('status', OrderPaymentRecordStatus::Paid)->count());
        $this->assertSame(1, InventoryReservation::query()->where('reference_id', $order->id)->where('status', InventoryReservationStatus::Active)->count());

        $duplicateOrphan = $this->postWebhook('evt_orphan_second_dup', 'payment.captured', $razorpayOrderId, 'pay_second', $payable, 'captured');
        $duplicateOrphan->assertOk();
        $duplicateOrphan->assertJson(['status' => 'superseded']);

        $attempt = $attempt->fresh();
        $this->assertSame('pay_first', $attempt->razorpay_payment_id);
        $this->assertSame('refund_requested', $attempt->gateway_response_snapshot['orphan_captures']['pay_second']['refund_status']);
        $refundRequests = Http::recorded()->filter(
            static fn (array $pair): bool => str_contains($pair[0]->url(), '/refund'),
        );
        $this->assertCount(1, $refundRequests);
        $this->assertSame($admin->id > 0, true);
    }

    public function test_orphan_refund_failure_leaves_pending_reconciliation_and_can_retry(): void
    {
        [$user] = $this->makeCustomer('S5-RZP-7');
        [$product] = $this->stockedProduct('s5-rzp-orphan-fail', 100000);
        $order = $this->placePricedOrder($user, 100000, $product);
        $store = LocalStore::query()->where('name', 'S5 Place Hub')->firstOrFail();
        $order->update([
            'assigned_store_id' => $store->id,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'store_assignment_mode' => 'manual',
        ]);

        $refundCalls = 0;
        Http::fake(function (Request $request) use (&$refundCalls): PromiseInterface {
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/orders')) {
                $this->remoteOrders++;

                return Http::response([
                    'id' => 'order_test_'.$this->remoteOrders,
                    'amount' => (int) $request['amount'],
                    'currency' => 'INR',
                ]);
            }

            if ($request->method() === 'POST' && str_contains($request->url(), '/refund')) {
                $refundCalls++;
                if ($refundCalls === 1) {
                    return Http::response(['error' => 'unavailable'], 500);
                }

                return Http::response(['id' => 'rfnd_retry', 'status' => 'processed']);
            }

            return Http::response(['id' => 'unexpected'], 404);
        });
        Http::preventStrayRequests();

        $started = app(StorefrontPaymentService::class)->initiate($user, $order, OrderPaymentMethod::Card, 'pay-orphan-fail-1');
        $payable = (int) $order->payable_amount_paise;
        $razorpayOrderId = (string) $started['attempt']->razorpay_order_id;

        $this->postWebhook('evt_orphan_fail_win', 'payment.captured', $razorpayOrderId, 'pay_keep', $payable, 'captured')
            ->assertJson(['status' => 'won']);

        $this->postWebhook('evt_orphan_fail_1', 'payment.captured', $razorpayOrderId, 'pay_retry', $payable, 'captured')
            ->assertJson(['status' => 'superseded']);

        $attempt = $started['attempt']->fresh();
        $this->assertSame('pay_keep', $attempt->razorpay_payment_id);
        $this->assertSame('pending_reconciliation', $attempt->gateway_response_snapshot['orphan_captures']['pay_retry']['refund_status']);

        $this->postWebhook('evt_orphan_fail_2', 'payment.captured', $razorpayOrderId, 'pay_retry', $payable, 'captured')
            ->assertJson(['status' => 'superseded']);

        $attempt = $attempt->fresh();
        $this->assertSame('pay_keep', $attempt->razorpay_payment_id);
        $this->assertSame('refund_requested', $attempt->gateway_response_snapshot['orphan_captures']['pay_retry']['refund_status']);
        $this->assertSame('rfnd_retry', $attempt->gateway_response_snapshot['orphan_captures']['pay_retry']['gateway_refund_id']);
        $this->assertSame(2, $refundCalls);
        $this->assertSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);
    }

    public function test_only_one_winning_capture_row_can_be_stored(): void
    {
        [$user] = $this->makeCustomer('S5-RZP-5');
        $order = $this->placePricedOrder($user, 100000);

        $first = RazorpayPayment::query()->create([
            'order_id' => $order->id,
            'attempt_no' => 1,
            'attempt_reference' => 'attempt-1',
            'amount_paise' => $order->payable_amount_paise,
            'currency' => 'INR',
            'status' => RazorpayPaymentStatus::Initiated,
            'is_winning_capture' => false,
            'idempotency_key' => 'unique-1',
        ]);
        $second = RazorpayPayment::query()->create([
            'order_id' => $order->id,
            'attempt_no' => 2,
            'attempt_reference' => 'attempt-2',
            'amount_paise' => $order->payable_amount_paise,
            'currency' => 'INR',
            'status' => RazorpayPaymentStatus::Initiated,
            'is_winning_capture' => false,
            'idempotency_key' => 'unique-2',
        ]);

        $first->update(['is_winning_capture' => true]);

        $threw = false;
        try {
            $second->update(['is_winning_capture' => true]);
        } catch (UniqueConstraintViolationException) {
            $threw = true;
        }

        $this->assertTrue($threw);
        $this->assertSame(1, RazorpayPayment::query()->where('order_id', $order->id)->where('is_winning_capture', true)->count());
    }

    private function fakeRazorpay(): void
    {
        Http::fake(function (Request $request): PromiseInterface {
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/orders')) {
                $this->remoteOrders++;

                return Http::response([
                    'id' => 'order_test_'.$this->remoteOrders,
                    'amount' => (int) $request['amount'],
                    'currency' => 'INR',
                ]);
            }

            if ($request->method() === 'POST' && str_contains($request->url(), '/refund')) {
                return Http::response(['id' => 'rfnd_test', 'status' => 'processed']);
            }

            return Http::response(['id' => 'unexpected'], 404);
        });
        Http::preventStrayRequests();
    }

    private function postWebhook(string $eventId, string $event, string $razorpayOrderId, string $paymentId, int $amount, string $status): TestResponse
    {
        $raw = json_encode([
            'event' => $event,
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => $paymentId,
                        'order_id' => $razorpayOrderId,
                        'amount' => $amount,
                        'currency' => 'INR',
                        'status' => $status,
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $raw, 'whsec_test_value');

        return $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
            'HTTP_X_RAZORPAY_EVENT_ID' => $eventId,
        ], $raw);
    }

    private function placePricedOrder(User $user, int $sellPaise, ?Product $product = null): Order
    {
        [$product, $package] = $product === null
            ? $this->stockedProduct('s5-rzp-'.substr(uniqid(), -6), $sellPaise)
            : [$product, $product->packages()->firstOrFail()];
        $address = $this->makeAddress($user->customerProfile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        $order = app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => 'morning',
            'idempotency_key' => 'place-'.uniqid(),
        ]);

        $this->assertSame(OrderItemLineType::ProductPackage, $order->items()->firstOrFail()->line_type);

        return $order;
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function stockedProduct(string $slug, int $sellPaise): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 's5-rzp-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Razorpay '.$slug,
            'slug' => $slug,
            'sku' => 'RZ-'.strtoupper(substr(md5($slug), 0, 8)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellPaise + 1000,
            'selling_price_paise' => $sellPaise,
            'is_active' => true,
            'short_description' => $slug,
        ]);
        $package = ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellPaise,
            'actual_price_paise' => $sellPaise + 1000,
            'is_default' => true,
            'display_order' => 1,
        ]);
        $this->stockProduct($product, '10.000');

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
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'S5 Checkout Area'],
            ['is_active' => true],
        );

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

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => $code,
        ]);
        $user->setRelation('customerProfile', $profile);

        return [$user, $profile];
    }

    private function makeSuperAdmin(): User
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::SuperAdmin->value);

        return $admin;
    }
}
