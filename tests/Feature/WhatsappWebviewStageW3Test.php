<?php

namespace Tests\Feature;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminNotificationType;
use App\Enums\AdminRole;
use App\Enums\CheckoutPaymentAttemptStatus;
use App\Enums\CouponApplicationMode;
use App\Enums\CouponEligibilityScope;
use App\Enums\CouponRedemptionStatus;
use App\Enums\DeliverySlot;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\ProductCashbackType;
use App\Enums\UnitOfMeasure;
use App\Enums\WalletTransactionSource;
use App\Events\AdminOperationalAlertOccurred;
use App\Exceptions\CartStockException;
use App\Http\Middleware\EnsureWebviewSession;
use App\Jobs\SendWhatsappOrderConfirmation;
use App\Livewire\Storefront\Cart as StorefrontCart;
use App\Livewire\Storefront\Checkout as StorefrontCheckout;
use App\Livewire\Storefront\Orders as StorefrontOrders;
use App\Livewire\Webview\Cart as WebviewCart;
use App\Livewire\Webview\Checkout as WebviewCheckout;
use App\Livewire\Webview\HeaderAddress;
use App\Livewire\Webview\Shop as WebviewShop;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\CartItem;
use App\Models\CartWeeklyBasketLine;
use App\Models\Category;
use App\Models\CheckoutPaymentAttempt;
use App\Models\City;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WeeklyBasket;
use App\Models\WhatsappOrderConfirmation;
use App\Services\AuditLogger;
use App\Services\CartAvailabilityService;
use App\Services\CartService;
use App\Services\CashbackSettings;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\CouponRedemptionService;
use App\Services\CustomerPortalService;
use App\Services\StorefrontCartPromotionService;
use App\Services\SystemSettingService;
use App\Services\WalletService;
use App\Services\WebviewCheckoutPaymentService;
use App\Services\WeeklyBasketService;
use App\Services\WhatsappOrderLinkService;
use Database\Seeders\RoleSeeder;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Stage W3: Razorpay payment in the /w webview checkout. Razorpay and WhatsJet are always faked.
 */
class WhatsappWebviewStageW3Test extends TestCase
{
    use RefreshDatabase;

    private const KEY_SECRET = 'test_secret_value';

    private const WEBHOOK_SECRET = 'whsec_test_value';

    private const ITEM_PAISE = 120000;

    private const DELIVERY_PAISE = 3500;

    private const GRAND_TOTAL_PAISE = 123500;

    private int $razorpayOrderCounter = 0;

    /** Keeps the PIN codes of the shoppers created in one test unique. */
    private int $shopperCounter = 0;

    /** @var array<string, array{order_id: string, amount: int, status: string}> */
    private array $remotePayments = [];

    /** @var list<array{path: string, amount: int}> */
    private array $refundCalls = [];

    /** @var list<array<string, mixed>> */
    private array $whatsJetCalls = [];

    /** success | failed | down */
    private string $whatsJetMode = 'success';

    private Product $product;

    private ProductPackage $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00', 'Asia/Kolkata'));

        config([
            'payment.gateway' => 'razorpay',
            'payment.razorpay.key_id' => 'rzp_test_key',
            'payment.razorpay.key_secret' => self::KEY_SECRET,
            'payment.razorpay.webhook_secret' => self::WEBHOOK_SECRET,
            'payment.razorpay.base_url' => 'https://razorpay.test/v1',
            'whatsjet.base_url' => 'https://whatsjet.test/api',
            'whatsjet.vendor_uid' => 'vendor-uid',
            'whatsjet.token' => 'whatsjet-token',
        ]);
        $this->app->forgetInstance(PaymentGatewayInterface::class);

        $this->fakeExternalServices();

        $category = Category::create(['name' => 'W3 Roots', 'slug' => 'w3-roots', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'W3 Basmati',
            'slug' => 'w3-basmati',
            'sku' => 'W3BASMATI',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => self::ITEM_PAISE + 1000,
            'selling_price_paise' => self::ITEM_PAISE,
            'is_active' => true,
            'short_description' => 'W3 Basmati',
        ]);
        $this->package = ProductPackage::create([
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => self::ITEM_PAISE,
            'actual_price_paise' => self::ITEM_PAISE + 1000,
            'is_default' => true,
            'display_order' => 1,
        ]);
        $this->stockProduct('50.000');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pay_creates_one_attempt_and_double_click_refresh_and_back_reuse_it(): void
    {
        $shopper = $this->makeShopper('Asha', '+919876500001');

        $first = $this->checkoutFor($shopper)->call('startPayment')->assertHasNoErrors();
        $attempt = CheckoutPaymentAttempt::query()->sole();

        $this->assertSame(self::GRAND_TOTAL_PAISE, (int) $attempt->amount_paise);
        $this->assertSame(CheckoutPaymentAttemptStatus::Initiated, $attempt->status);
        $this->assertStringStartsWith('wv-', $attempt->idempotency_key);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1, $this->razorpayOrderCounter);

        $js = $this->openedCheckoutJs($first);
        $this->assertStringContainsString('webviewOpenRazorpay', $js);
        $this->assertStringContainsString((string) $attempt->razorpay_order_id, $js);
        $this->assertStringContainsString((string) self::GRAND_TOTAL_PAISE, $js);
        $this->assertStringNotContainsString(self::KEY_SECRET, $js);

        // Double click on the same component, a refresh (new component) and a back-button return all reuse it.
        $first->call('startPayment')->call('startPayment');
        $this->checkoutFor($shopper)->call('startPayment');

        $this->assertSame(1, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(1, $this->razorpayOrderCounter);
        $this->assertSame($attempt->razorpay_order_id, CheckoutPaymentAttempt::query()->sole()->razorpay_order_id);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'webview.checkout.payment_started')->where('new_state->reused', false)->count());
    }

    public function test_pay_revalidates_on_the_server_and_creates_no_attempt_when_invalid(): void
    {
        $shopper = $this->makeShopper('Bala', '+919876500002');

        // Below the minimum order (app setting): no attempt, no Razorpay order.
        CartItem::query()->delete();
        $smallCategory = Category::create(['name' => 'W3 Small', 'slug' => 'w3-small', 'is_active' => true]);
        $small = Product::create([
            'category_id' => $smallCategory->id,
            'name' => 'W3 Small',
            'slug' => 'w3-small-item',
            'sku' => 'W3SMALL',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 6000,
            'selling_price_paise' => 5000,
            'is_active' => true,
            'short_description' => 'Small',
        ]);
        $smallPack = ProductPackage::create([
            'product_id' => $small->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 5000,
            'actual_price_paise' => 6000,
            'is_default' => true,
            'display_order' => 1,
        ]);
        $this->stockProduct('10.000', $small);
        app(CartService::class)->add($shopper['profile']->user, $small->id, $smallPack->id, 1);

        $this->checkoutFor($shopper)->call('startPayment')->assertSee('Minimum order');
        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(0, $this->razorpayOrderCounter);

        // A stale / tampered delivery date and a foreign address are rejected too.
        app(CartService::class)->add($shopper['profile']->user, $this->product->id, $this->package->id, 1);
        $component = $this->checkoutFor($shopper);
        $component->set('scheduledDeliveryDate', '2026-12-21')->call('startPayment')->assertHasErrors(['scheduledDeliveryDate']);
        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());

        $other = $this->makeShopper('Chitra', '+919876500003');
        $component = $this->checkoutFor($shopper);
        $component->set('customerAddressId', $other['address']->id);
        // The component resolves the selected address among the customer's own addresses only.
        $component->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->latest('id')->first();
        $this->assertNotNull($attempt);
        $this->assertSame($shopper['address']->id, (int) $attempt->customer_address_id);
    }

    public function test_cart_change_creates_a_new_attempt_and_makes_the_old_one_unusable(): void
    {
        $shopper = $this->makeShopper('Devi', '+919876500004');

        $this->checkoutFor($shopper)->call('startPayment');
        $old = CheckoutPaymentAttempt::query()->sole();

        app(CartService::class)->add($shopper['profile']->user, $this->product->id, $this->package->id, 1);

        $this->checkoutFor($shopper)->call('startPayment');

        $this->assertSame(2, CheckoutPaymentAttempt::query()->count());
        $new = CheckoutPaymentAttempt::query()->where('id', '!=', $old->id)->sole();
        $this->assertSame(CheckoutPaymentAttemptStatus::Superseded, $old->fresh()->status);
        $this->assertSame(CheckoutPaymentAttemptStatus::Initiated, $new->status);
        $this->assertNotSame($old->razorpay_order_id, $new->razorpay_order_id);
        $this->assertSame(self::GRAND_TOTAL_PAISE + self::ITEM_PAISE, (int) $new->amount_paise);

        // Money that still lands on the old Razorpay order creates no order and is refunded, never kept silently.
        $this->registerRemotePayment('pay_old_tab', (string) $old->razorpay_order_id, (int) $old->amount_paise);
        $this->postWebhook('evt_old_tab', 'payment.captured', (string) $old->razorpay_order_id, 'pay_old_tab', (int) $old->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'unfulfilled']);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame([['path' => 'payments/pay_old_tab/refund', 'amount' => (int) $old->amount_paise]], $this->refundCalls);
        $this->assertSame('processed', $old->fresh()->gateway_response_snapshot['unfulfilled_refund']['status']);
    }

    public function test_wrong_signature_and_wrong_amount_are_rejected(): void
    {
        $shopper = $this->makeShopper('Eswar', '+919876500005');
        $component = $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;

        $this->registerRemotePayment('pay_sig', $razorpayOrderId, (int) $attempt->amount_paise);
        $component->call('confirmRazorpayPayment', 'pay_sig', $razorpayOrderId, 'forged-signature')
            ->assertNoRedirect()
            ->assertSee('could not verify that payment');

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(CheckoutPaymentAttemptStatus::Initiated, $attempt->fresh()->status);
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'webview.checkout.payment_rejected')->where('new_state->reason', 'invalid_signature')->count());

        // A genuine signature for a payment whose captured amount differs from the server amount creates no order.
        $this->registerRemotePayment('pay_short', $razorpayOrderId, 100);
        $component->call('confirmRazorpayPayment', 'pay_short', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_short'));

        $this->assertSame(0, Order::query()->count());
        $failed = $attempt->fresh();
        $this->assertSame(CheckoutPaymentAttemptStatus::Failed, $failed->status);
        $this->assertSame('amount_mismatch', $failed->failure_code);
        $this->assertSame(1, CartItem::query()->whereNull('committed_order_id')->count());
    }

    public function test_another_customer_cannot_use_or_view_the_attempt_or_the_order(): void
    {
        $owner = $this->makeShopper('Farida', '+919876500006');
        $intruder = $this->makeShopper('Gopal', '+919876500007');

        $this->checkoutFor($owner)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;
        $this->registerRemotePayment('pay_owner', $razorpayOrderId, (int) $attempt->amount_paise);

        // The intruder holds a perfectly valid signature but the attempt is not theirs.
        $this->checkoutFor($intruder)
            ->call('confirmRazorpayPayment', 'pay_owner', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_owner'))
            ->assertNoRedirect();
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(CheckoutPaymentAttemptStatus::Initiated, $attempt->fresh()->status);

        $this->actingAs($intruder['profile']->user, 'webview')
            ->get(route('whatsapp.webview.order-confirmation', ['publicReference' => $attempt->public_reference]))
            ->assertNotFound();

        $this->checkoutFor($owner)->call('confirmRazorpayPayment', 'pay_owner', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_owner'));
        $order = Order::query()->sole();

        foreach ([$attempt->public_reference, $order->order_code] as $reference) {
            $this->actingAs($intruder['profile']->user, 'webview')
                ->get(route('whatsapp.webview.order-confirmation', ['publicReference' => $reference]))
                ->assertNotFound();

            $this->actingAs($owner['profile']->user, 'webview')
                ->get(route('whatsapp.webview.order-confirmation', ['publicReference' => $reference]))
                ->assertOk()
                ->assertSee($order->order_code);
        }

        $this->assertSame(1, CartItem::query()->whereNull('committed_order_id')->count(), 'The intruder basket stays untouched.');
    }

    public function test_callback_then_webhook_create_exactly_one_order_with_server_totals(): void
    {
        $shopper = $this->makeShopper('Hari', '+919876500008');
        $component = $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;
        $this->registerRemotePayment('pay_one', $razorpayOrderId, (int) $attempt->amount_paise);

        $component->call('confirmRazorpayPayment', 'pay_one', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_one'))
            ->assertRedirect(route('whatsapp.webview.order-confirmation', ['publicReference' => $attempt->public_reference]));

        $order = Order::query()->sole();
        $this->assertSame(self::GRAND_TOTAL_PAISE, (int) $order->payable_amount_paise);
        $this->assertSame((int) $attempt->amount_paise, (int) $order->payable_amount_paise);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame('2026-12-22', $order->scheduled_delivery_date->toDateString());
        $this->assertSame(CheckoutPaymentAttemptStatus::Completed, $attempt->fresh()->status);
        $this->assertSame($order->id, (int) $attempt->fresh()->order_id);
        $this->assertSame(0, CartItem::query()->whereNull('committed_order_id')->count(), 'Cart is cleared once the order exists.');
        $this->assertSame(1, OrderPayment::query()->where('status', OrderPaymentRecordStatus::Paid)->count());

        // The backup webhook for the very same capture finds the finished attempt and returns it.
        $this->postWebhook('evt_after_callback', 'payment.captured', $razorpayOrderId, 'pay_one', (int) $attempt->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'duplicate']);
        $this->postWebhook('evt_order_paid', 'order.paid', $razorpayOrderId, 'pay_one', (int) $attempt->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'duplicate']);

        // And a second browser callback (refresh on the success handler) is equally harmless.
        $this->checkoutFor($shopper)
            ->call('confirmRazorpayPayment', 'pay_one', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_one'))
            ->assertRedirect(route('whatsapp.webview.order-confirmation', ['publicReference' => $attempt->public_reference]));

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, OrderPayment::query()->count());
        $outcomes = AdminAuditLog::query()
            ->where('action', 'checkout.payment_attempt_capture_processed')
            ->orderBy('id')
            ->get()
            ->map(fn (AdminAuditLog $log): mixed => $log->new_state['outcome'] ?? null)
            ->all();
        $this->assertSame(['won', 'duplicate', 'duplicate', 'duplicate'], $outcomes);
    }

    public function test_webhook_alone_finishes_the_order_when_the_customer_closes_the_tab(): void
    {
        $shopper = $this->makeShopper('Indu', '+919876500009');
        $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;

        // Before the webhook arrives the confirmation page says "confirming" and refreshes itself.
        $reference = route('whatsapp.webview.order-confirmation', ['publicReference' => $attempt->public_reference]);
        $this->actingAs($shopper['profile']->user, 'webview')
            ->get($reference)
            ->assertOk()
            ->assertSee('Confirming your payment')
            ->assertSee('wire:poll', false)
            ->assertDontSee('Order Confirmed');

        $this->postWebhook('evt_tab_closed', 'payment.captured', $razorpayOrderId, 'pay_tab', (int) $attempt->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'won']);

        $order = Order::query()->sole();
        $this->actingAs($shopper['profile']->user, 'webview')
            ->get($reference)
            ->assertOk()
            ->assertSee('Order Confirmed')
            ->assertDontSee('wire:poll', false)
            ->assertSee($order->order_code)
            ->assertSee('Tuesday, 22 December 2026')
            ->assertSee('W3 Basmati')
            ->assertSee('₹1,235')
            ->assertSee('Paid');

        // A duplicate delivery of the same event changes nothing.
        $this->postWebhook('evt_tab_closed', 'payment.captured', $razorpayOrderId, 'pay_tab', (int) $attempt->amount_paise)->assertOk();
        $this->assertSame(1, Order::query()->count());
    }

    public function test_paid_but_out_of_stock_creates_no_order_and_takes_the_refund_path_once(): void
    {
        $shopper = $this->makeShopper('Jaya', '+919876500010');
        $component = $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;
        $this->registerRemotePayment('pay_stockout', $razorpayOrderId, (int) $attempt->amount_paise);

        // Stock disappears after the customer opened Razorpay but before the capture is finalized.
        StoreInventory::query()->update(['quantity_on_hand' => '0.000']);

        $component->call('confirmRazorpayPayment', 'pay_stockout', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_stockout'))
            ->assertRedirect(route('whatsapp.webview.order-confirmation', ['publicReference' => $attempt->public_reference]));

        $this->assertSame(0, Order::query()->count());
        $failed = $attempt->fresh();
        $this->assertSame(CheckoutPaymentAttemptStatus::Failed, $failed->status);
        $this->assertSame('order_creation_failed', $failed->failure_code);
        $this->assertSame('pay_stockout', $failed->razorpay_payment_id);
        $this->assertSame('processed', $failed->gateway_response_snapshot['unfulfilled_refund']['status']);
        $this->assertSame([['path' => 'payments/pay_stockout/refund', 'amount' => (int) $attempt->amount_paise]], $this->refundCalls);
        $this->assertSame(1, CartItem::query()->whereNull('committed_order_id')->count(), 'The basket is kept.');

        $this->actingAs($shopper['profile']->user, 'webview')
            ->get(route('whatsapp.webview.order-confirmation', ['publicReference' => $attempt->public_reference]))
            ->assertOk()
            ->assertSee('We could not place your order')
            ->assertSee('being refunded')
            ->assertDontSee('Order Confirmed');

        // Webhook retries and a second callback never send a second refund or create an order.
        $this->postWebhook('evt_stockout', 'payment.captured', $razorpayOrderId, 'pay_stockout', (int) $attempt->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'unfulfilled']);
        $this->postWebhook('evt_stockout_retry', 'payment.captured', $razorpayOrderId, 'pay_stockout', (int) $attempt->amount_paise)->assertOk();

        $this->assertSame(0, Order::query()->count());
        $this->assertCount(1, $this->refundCalls);
        $this->assertSame(0, count($this->whatsJetCalls), 'No order confirmation for a refunded payment.');
    }

    public function test_failed_cancelled_or_dismissed_payment_keeps_the_cart_and_creates_no_order(): void
    {
        $shopper = $this->makeShopper('Kiran', '+919876500011');
        $component = $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();

        $component->call('paymentDismissed')
            ->assertSee('Payment was not completed')
            ->call('paymentFailed')
            ->assertSee('did not go through');

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1, CartItem::query()->whereNull('committed_order_id')->count());
        $this->assertSame(CheckoutPaymentAttemptStatus::Initiated, $attempt->fresh()->status);

        // Retrying after a dismissed modal reuses the same Razorpay order.
        $component->call('startPayment');
        $this->assertSame(1, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(1, $this->razorpayOrderCounter);

        // Razorpay reports the payment as failed: the attempt is closed, a retry opens a fresh one.
        $this->postWebhook('evt_failed', 'payment.failed', (string) $attempt->razorpay_order_id, 'pay_failed', (int) $attempt->amount_paise, 'failed')
            ->assertOk()
            ->assertJson(['status' => 'failed']);
        $this->assertSame(CheckoutPaymentAttemptStatus::Failed, $attempt->fresh()->status);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1, CartItem::query()->whereNull('committed_order_id')->count());

        $this->actingAs($shopper['profile']->user, 'webview')
            ->get(route('whatsapp.webview.order-confirmation', ['publicReference' => $attempt->public_reference]))
            ->assertOk()
            ->assertSee('Payment failed')
            ->assertSee('Back to Checkout');

        $this->checkoutFor($shopper)->call('startPayment');
        $this->assertSame(2, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(2, $this->razorpayOrderCounter);
    }

    public function test_unconfirmed_callback_redirects_to_the_pending_page_until_the_webhook_arrives(): void
    {
        $shopper = $this->makeShopper('Latha', '+919876500012');
        $component = $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;

        $this->registerRemotePayment('pay_auth', $razorpayOrderId, (int) $attempt->amount_paise, 'authorized');
        $component->call('confirmRazorpayPayment', 'pay_auth', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_auth'))
            ->assertRedirect(route('whatsapp.webview.order-confirmation', ['publicReference' => $attempt->public_reference]));

        $this->assertSame(0, Order::query()->count());
        $this->actingAs($shopper['profile']->user, 'webview')
            ->get(route('whatsapp.webview.order-confirmation', ['publicReference' => $attempt->public_reference]))
            ->assertSee('Confirming your payment');

        $this->postWebhook('evt_auth_captured', 'payment.captured', $razorpayOrderId, 'pay_auth', (int) $attempt->amount_paise)->assertOk();
        $this->assertSame(1, Order::query()->count());
    }

    public function test_whatsapp_confirmation_is_sent_once_with_order_reference_total_and_delivery_date(): void
    {
        $shopper = $this->makeShopper('Meena', '+919876500013');
        $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;

        $this->postWebhook('evt_wa_1', 'payment.captured', $razorpayOrderId, 'pay_wa', (int) $attempt->amount_paise)->assertOk();
        $this->postWebhook('evt_wa_2', 'order.paid', $razorpayOrderId, 'pay_wa', (int) $attempt->amount_paise)->assertOk();
        $this->checkoutFor($shopper)->call('confirmRazorpayPayment', 'pay_wa', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_wa'));

        $order = Order::query()->sole();
        $this->assertCount(1, $this->whatsJetCalls);
        $call = $this->whatsJetCalls[0];
        $this->assertSame('919876500013', $call['phone_number']);
        $this->assertStringContainsString($order->order_code, $call['message_body']);
        $this->assertStringContainsString('₹1,235', $call['message_body']);
        $this->assertStringContainsString('Tue, 22 Dec 2026', $call['message_body']);

        $confirmation = WhatsappOrderConfirmation::query()->sole();
        $this->assertSame($order->id, (int) $confirmation->order_id);
        $this->assertSame(WhatsappOrderConfirmation::STATUS_SENT, $confirmation->status);
        $this->assertNotNull($confirmation->sent_at);

        // Re-running the job for the same order never sends a second message.
        SendWhatsappOrderConfirmation::dispatchSync($order->id);
        $this->assertCount(1, $this->whatsJetCalls);
        $this->assertSame(1, WhatsappOrderConfirmation::query()->count());
    }

    public function test_whatsapp_failure_never_breaks_the_order_and_is_not_retried_endlessly(): void
    {
        $this->whatsJetMode = 'failed';
        $shopper = $this->makeShopper('Nalini', '+919876500014');
        $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();

        $this->postWebhook('evt_wa_fail', 'payment.captured', (string) $attempt->razorpay_order_id, 'pay_wa_fail', (int) $attempt->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'won']);

        $order = Order::query()->sole();
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(CheckoutPaymentAttemptStatus::Completed, $attempt->fresh()->status);

        $confirmation = WhatsappOrderConfirmation::query()->sole();
        $this->assertSame(WhatsappOrderConfirmation::STATUS_FAILED, $confirmation->status);
        $this->assertSame('whatsjet_rejected', $confirmation->failure_reason);
        $this->assertNotNull($confirmation->failed_at);
        $this->assertCount(1, $this->whatsJetCalls);

        // "failed" from WhatsJet is final: replays and re-dispatches do not call WhatsJet again.
        $this->postWebhook('evt_wa_fail_again', 'payment.captured', (string) $attempt->razorpay_order_id, 'pay_wa_fail', (int) $attempt->amount_paise)->assertOk();
        SendWhatsappOrderConfirmation::dispatchSync($order->id);
        $this->assertCount(1, $this->whatsJetCalls);
        $this->assertSame(1, Order::query()->count());
    }

    public function test_whatsapp_outage_leaves_the_confirmation_retryable_and_a_later_run_sends_it_once(): void
    {
        $this->whatsJetMode = 'down';
        $shopper = $this->makeShopper('Omana', '+919876500015');
        $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();

        $this->postWebhook('evt_wa_down', 'payment.captured', (string) $attempt->razorpay_order_id, 'pay_wa_down', (int) $attempt->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'won']);

        $order = Order::query()->sole();
        $confirmation = WhatsappOrderConfirmation::query()->sole();
        $this->assertSame(WhatsappOrderConfirmation::STATUS_PENDING, $confirmation->status);
        $this->assertSame('whatsjet_unreachable', $confirmation->failure_reason);
        $this->assertNull($confirmation->sent_at);

        $this->whatsJetMode = 'success';
        SendWhatsappOrderConfirmation::dispatchSync($order->id);
        SendWhatsappOrderConfirmation::dispatchSync($order->id);

        $this->assertSame(WhatsappOrderConfirmation::STATUS_SENT, $confirmation->fresh()->status);
        $this->assertCount(2, $this->whatsJetCalls, 'One failed attempt during the outage and exactly one successful send.');
    }

    public function test_a_payment_started_on_a_replaced_link_still_finalizes_sends_the_confirmation_and_the_new_link_sees_the_cart(): void
    {
        $shopper = $this->makeShopper('Link Swap', '+919876500301');
        $profile = $shopper['profile'];
        $links = app(WhatsappOrderLinkService::class);
        $replaced = 'This link has expired or was replaced by a newer one. Send Hi on WhatsApp to get a fresh link.';

        // Link A is opened and a payment is started from it.
        Carbon::setTestNow(now()->addMinutes(3));
        $linkA = $links->issue($profile, '919876500301');
        $this->assertNotNull($linkA);
        $this->get('/w/'.$linkA['token'])->assertRedirect(route('whatsapp.webview.home'));
        $sessionA = session()->all();

        $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;

        // Link B is sent and opened in a new browser session: A ends, the server-side cart stays.
        Carbon::setTestNow(now()->addMinutes(3));
        $linkB = $links->issue($profile, '919876500301');
        $this->assertNotNull($linkB);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get('/w/'.$linkB['token'])->assertRedirect(route('whatsapp.webview.home'));
        $this->assertFalse($linkA['link']->fresh()->expires_at->isFuture());
        $this->assertTrue($linkB['link']->fresh()->expires_at->isFuture());
        $this->get('/w/cart')->assertOk()->assertSee('W3 Basmati');
        $this->get('/w/address')->assertOk()->assertSee('7 Harvest Lane');
        $this->assertSame(1, CartItem::query()->count());

        // The old browser session is turned away...
        $sessionB = session()->all();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withSession($sessionA)->get('/w/cart')->assertStatus(410)->assertSee($replaced);

        // ...but the payment it started still finalizes: the webhook and the browser callback need no valid session.
        $this->postWebhook('evt_swap', 'payment.captured', $razorpayOrderId, 'pay_swap', (int) $attempt->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'won']);

        $order = Order::query()->sole();
        $this->assertSame((int) $attempt->amount_paise, (int) $order->payable_amount_paise);
        $this->assertCount(1, $this->whatsJetCalls);
        $this->assertStringContainsString($order->order_code, $this->whatsJetCalls[0]['message_body']);
        $this->assertSame('919876500301', $this->whatsJetCalls[0]['phone_number']);
        $this->assertSame(WhatsappOrderConfirmation::STATUS_SENT, WhatsappOrderConfirmation::query()->sole()->status);

        $this->checkoutFor($shopper)->call('confirmRazorpayPayment', 'pay_swap', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_swap'));
        $this->assertSame(1, Order::query()->count());
        $this->assertCount(1, $this->whatsJetCalls, 'The confirmation is sent once.');

        // The new session is still valid.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withSession($sessionB)->get('/w')->assertOk();
    }

    public function test_webhook_only_finalize_empties_the_paid_cart_and_a_new_hi_link_shows_an_empty_cart(): void
    {
        $shopper = $this->makeShopper('Cart Webhook', '+919876500401');
        $user = $shopper['profile']->user;
        $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $this->assertSame(1, CartItem::query()->count());

        // The customer closed the tab after paying: only the webhook arrives.
        $this->postWebhook('evt_cart_only', 'payment.captured', (string) $attempt->razorpay_order_id, 'pay_cart_only', (int) $attempt->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'won']);

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(0, CartItem::query()->count(), 'The paid lines are deleted, not just hidden.');
        $this->assertSame(0, app(CartService::class)->totalQuantityForUser($user));

        // The customer sends "Hi" again: a fresh link opens onto an empty cart that cannot be paid twice.
        Carbon::setTestNow(now()->addMinutes(3));
        $fresh = app(WhatsappOrderLinkService::class)->issue($shopper['profile'], '919876500401');
        $this->assertNotNull($fresh);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get('/w/'.$fresh['token'])->assertRedirect(route('whatsapp.webview.home'));
        $this->get('/w/cart')->assertOk()->assertDontSee('W3 Basmati');

        $this->checkoutFor($shopper)->call('startPayment');
        $this->assertSame(1, CheckoutPaymentAttempt::query()->count(), 'An empty cart starts no new payment.');
        $this->assertSame(1, $this->razorpayOrderCounter);
    }

    public function test_callback_and_webhook_in_either_order_and_replays_clear_the_cart_once_and_keep_later_additions(): void
    {
        // Callback first, then webhook replays.
        $first = $this->makeShopper('Cart Callback', '+919876500402');
        $component = $this->checkoutFor($first)->call('startPayment');
        $attemptOne = CheckoutPaymentAttempt::query()->sole();
        $orderIdOne = (string) $attemptOne->razorpay_order_id;
        $this->registerRemotePayment('pay_cb_first', $orderIdOne, (int) $attemptOne->amount_paise);

        $component->call('confirmRazorpayPayment', 'pay_cb_first', $orderIdOne, $this->signature($orderIdOne, 'pay_cb_first'));
        $this->assertSame(0, CartItem::query()->count());

        // Something added after the payment is a different line and must survive every replay.
        app(CartService::class)->add($first['profile']->user, $this->product->id, $this->package->id, 2);
        $this->assertSame(1, CartItem::query()->count());

        $this->postWebhook('evt_cb_first', 'payment.captured', $orderIdOne, 'pay_cb_first', (int) $attemptOne->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'duplicate']);
        $this->postWebhook('evt_cb_first_paid', 'order.paid', $orderIdOne, 'pay_cb_first', (int) $attemptOne->amount_paise)->assertOk();
        $this->checkoutFor($first)->call('confirmRazorpayPayment', 'pay_cb_first', $orderIdOne, $this->signature($orderIdOne, 'pay_cb_first'));

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, CartItem::query()->count(), 'The later addition is kept.');
        $this->assertSame(2, (int) CartItem::query()->sole()->quantity);
        $this->assertNull(CartItem::query()->sole()->committed_order_id);

        // Webhook first, then the callback, for another customer.
        $second = $this->makeShopper('Cart Webhook First', '+919876500403');
        $componentTwo = $this->checkoutFor($second)->call('startPayment');
        $attemptTwo = CheckoutPaymentAttempt::query()->latest('id')->first();
        $orderIdTwo = (string) $attemptTwo->razorpay_order_id;
        $this->registerRemotePayment('pay_wh_first', $orderIdTwo, (int) $attemptTwo->amount_paise);
        $this->assertSame(2, CartItem::query()->count());

        $this->postWebhook('evt_wh_first', 'payment.captured', $orderIdTwo, 'pay_wh_first', (int) $attemptTwo->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'won']);
        $this->assertSame(1, CartItem::query()->count(), 'Only the first customer later addition remains.');

        $componentTwo->call('confirmRazorpayPayment', 'pay_wh_first', $orderIdTwo, $this->signature($orderIdTwo, 'pay_wh_first'));
        $this->postWebhook('evt_wh_first_again', 'payment.captured', $orderIdTwo, 'pay_wh_first', (int) $attemptTwo->amount_paise)->assertOk();

        $this->assertSame(2, Order::query()->count());
        $this->assertSame(1, OrderPayment::query()->where('status', OrderPaymentRecordStatus::Paid)->where('order_id', (int) $attemptTwo->fresh()->order_id)->count());
        $this->assertSame(1, CartItem::query()->count());
        $this->assertSame(0, CartItem::query()->whereIn('cart_id', function ($query) use ($second): void {
            $query->select('id')->from('carts')->where('user_id', $second['profile']->user->id);
        })->count());
    }

    public function test_a_failed_or_refunded_payment_leaves_the_cart_exactly_as_it_was(): void
    {
        $shopper = $this->makeShopper('Cart Refund', '+919876500404');
        $component = $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;
        $this->registerRemotePayment('pay_cart_refund', $razorpayOrderId, (int) $attempt->amount_paise);
        $before = CartItem::query()->sole()->only(['id', 'quantity', 'committed_order_id']);

        StoreInventory::query()->update(['quantity_on_hand' => '0.000']);
        $component->call('confirmRazorpayPayment', 'pay_cart_refund', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_cart_refund'));
        $this->postWebhook('evt_cart_refund', 'payment.captured', $razorpayOrderId, 'pay_cart_refund', (int) $attempt->amount_paise)->assertOk();

        $this->assertSame(0, Order::query()->count());
        $this->assertCount(1, $this->refundCalls);
        $this->assertSame($before, CartItem::query()->sole()->only(['id', 'quantity', 'committed_order_id']));
    }

    public function test_main_storefront_orders_never_send_a_webview_whatsapp_confirmation(): void
    {
        $shopper = $this->makeShopper('Padma', '+919876500016');
        $user = $shopper['profile']->user;

        $started = app(CheckoutPaymentAttemptService::class)->initiate($user, [
            'customer_address_id' => $shopper['address']->id,
            'scheduled_delivery_date' => '2026-12-22',
            'delivery_slot' => 'morning',
            'payment_method' => 'upi',
            'idempotency_key' => 'main-site-key-1',
        ]);
        $attempt = $started['attempt'];

        $this->postWebhook('evt_main', 'payment.captured', (string) $attempt->razorpay_order_id, 'pay_main', (int) $attempt->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'won']);

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(0, CartItem::query()->count(), 'The main storefront cart is emptied by the same finalize step.');
        $this->assertSame(0, WhatsappOrderConfirmation::query()->count());
        $this->assertCount(0, $this->whatsJetCalls);
    }

    public function test_checkout_page_loads_plain_razorpay_script_without_browser_storage_keys(): void
    {
        $shopper = $this->makeShopper('Qamar', '+919876500017');

        $html = $this->actingAs($shopper['profile']->user, 'webview')
            ->get('/w/checkout')
            ->assertOk()
            ->assertSee('webview/js/razorpay-checkout.js', false)
            ->assertSee('data-testid="checkout-pay-btn"', false)
            ->assertDontSee('Payment coming next')
            ->getContent();

        $this->assertDoesNotMatchRegularExpression('/\b(localStorage|sessionStorage)\b/', (string) $html);

        $script = File::get(public_path('webview/js/razorpay-checkout.js'));
        $this->assertDoesNotMatchRegularExpression('/\b(localStorage|sessionStorage|indexedDB|document\.cookie)\b/', $script);
        $this->assertStringContainsString('checkout.razorpay.com/v1/checkout.js', $script);
        $this->assertStringNotContainsString('key_secret', $script);
    }

    public function test_selecting_an_address_stores_it_server_side_dispatches_the_event_and_pay_uses_it(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500041');
        $second = $this->addSecondAddress($shopper, 'Indiranagar Test', '9 Second Street');

        $component = $this->checkoutFor($shopper)
            ->assertSet('customerAddressId', $shopper['address']->id)
            ->call('selectAddress', $second->id)
            ->assertHasNoErrors()
            ->assertSet('customerAddressId', $second->id)
            ->assertDispatched('webview-address-selected')
            ->assertSee('9 Second Street');

        $this->assertSame($second->id, (int) session(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY));

        // A fresh page load (new component) keeps the selection, and Pay creates its attempt for it.
        $reloaded = $this->checkoutFor($shopper)->assertSet('customerAddressId', $second->id);
        $reloaded->call('startPayment')->assertHasNoErrors();

        $attempt = CheckoutPaymentAttempt::query()->latest('id')->firstOrFail();
        $this->assertSame($second->id, (int) $attempt->customer_address_id);
        $this->assertNotSame($shopper['address']->id, (int) $attempt->customer_address_id);
        $this->assertStringContainsString('Second Recipient', $this->openedCheckoutJs($reloaded));
    }

    public function test_another_customers_address_id_cannot_be_selected(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500042');
        $other = $this->makeShopper('Chitra', '+919876500043');

        $this->checkoutFor($shopper)
            ->call('selectAddress', $other['address']->id)
            ->assertHasErrors('customerAddressId')
            ->assertNotDispatched('webview-address-selected')
            ->assertSet('customerAddressId', $shopper['address']->id);

        $this->assertNotSame($other['address']->id, (int) session(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY));
    }

    public function test_the_default_address_is_used_when_nothing_valid_is_selected(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500044');
        $second = $this->addSecondAddress($shopper, 'Jayanagar Test', '11 Default Road');
        CustomerAddress::query()->whereKey($shopper['address']->id)->update(['is_default' => false]);
        $second->forceFill(['is_default' => true])->save();

        $this->checkoutFor($shopper)->assertSet('customerAddressId', $second->id);

        // A selection that no longer belongs to the customer falls back to the default as well.
        session()->put(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY, 999999);
        $this->checkoutFor($shopper)->assertSet('customerAddressId', $second->id);
    }

    public function test_header_pill_shows_the_selected_area_and_pin_updates_on_selection_and_falls_back_to_add_address(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500045');
        $second = $this->addSecondAddress($shopper, 'Indiranagar Test', '9 Second Street');
        $first = $shopper['address'];

        $pill = Livewire::actingAs($shopper['profile']->user, 'webview')
            ->test(HeaderAddress::class)
            ->assertSee($first->area.' · '.$first->pincode)
            ->assertDontSee('Add address');

        session()->put(WhatsappOrderLinkService::SESSION_CHECKOUT_ADDRESS_KEY, $second->id);
        $pill->dispatch('webview-address-selected')
            ->assertSee('Indiranagar Test · '.$second->pincode)
            ->assertDontSee($first->area.' · ');

        CustomerAddress::query()->where('customer_profile_id', $shopper['profile']->id)->update(['is_active' => false]);
        Livewire::actingAs($shopper['profile']->user, 'webview')
            ->test(HeaderAddress::class)
            ->assertSee('Add address');
    }

    public function test_pages_render_the_header_pill_and_only_checkout_opens_the_sheet_from_it(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500046');
        $label = $shopper['address']->area.' · '.$shopper['address']->pincode;

        $cart = $this->actingAs($shopper['profile']->user, 'webview')->get('/w/cart')->assertOk()
            ->assertSee('data-testid="header-address-label"', false)
            ->assertSee($label);
        $this->assertStringNotContainsString('aria-haspopup="dialog"', (string) $cart->getContent());

        $checkout = $this->actingAs($shopper['profile']->user, 'webview')->get('/w/checkout')->assertOk()
            ->assertSee($label)
            ->assertSee('id="address-sheet" hidden wire:ignore.self', false);
        $this->assertMatchesRegularExpression('/<a[^>]+class="address-pill[^>]+data-sheet/s', (string) $checkout->getContent());
    }

    public function test_the_sheet_can_actually_be_hidden_and_its_state_survives_livewire_morphs(): void
    {
        // Root cause of the sheet never closing: `.bsheet { display: flex }` overrides the UA [hidden] rule.
        $css = File::get(public_path('webview/css/checkout-pages.css'));
        $this->assertMatchesRegularExpression('/\.bsheet\[hidden\]\s*\{\s*display:\s*none/', $css);

        $js = File::get(public_path('webview/js/address-sheet.js'));
        $this->assertStringContainsString('webview-address-selected', $js);
        $this->assertStringContainsString('data-close-sheet', $js);
        $this->assertStringContainsString('"Escape"', $js);
    }

    public function test_header_shows_the_real_logo_from_public_webview_images(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500047');

        $this->actingAs($shopper['profile']->user, 'webview')->get('/w')->assertOk()
            ->assertSee('src="'.asset('webview/images/naati-fresh-logo.png').'"', false)
            ->assertSee('alt="Naati Fresh"', false)
            ->assertSee('href="'.route('whatsapp.webview.home').'"', false);

        $logo = public_path('webview/images/naati-fresh-logo.png');
        $this->assertFileExists($logo);
        $info = getimagesize($logo);
        $this->assertSame('image/png', $info['mime']);
        $this->assertGreaterThanOrEqual(96, $info[1], 'Stored high enough to stay crisp at ~30px on 3x screens.');
    }

    public function test_layout_has_a_plain_viewport_and_checkout_js_is_only_loaded_from_razorpay_over_https(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500048');
        $html = $this->actingAs($shopper['profile']->user, 'webview')->get('/w/checkout')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<meta name="viewport" content="width=device-width, initial-scale=1[^"]*">/', $html);
        $this->assertDoesNotMatchRegularExpression('/<meta name="viewport"[^>]*(maximum-scale|minimum-scale|user-scalable)/', $html);

        // The page itself never embeds checkout.js; the bridge loads it lazily, from one https URL.
        $this->assertStringNotContainsString('checkout.razorpay.com', $html);

        $js = File::get(public_path('webview/js/razorpay-checkout.js'));
        $this->assertSame(1, substr_count($js, 'checkout.razorpay.com'));
        $this->assertStringContainsString("'https://checkout.razorpay.com/v1/checkout.js'", $js);
        $this->assertStringNotContainsString('http://', $js);
        $this->assertStringNotContainsString('checkout.razorpay.com/v1/checkout-', $js);
    }

    public function test_razorpay_bridge_passes_only_the_standard_options(): void
    {
        $js = File::get(public_path('webview/js/razorpay-checkout.js'));

        foreach (['key: payload.keyId', 'order_id: payload.orderId', 'amount: payload.amount', "currency: payload.currency || 'INR'",
            "name: payload.brand || 'Naati Fresh'", 'description:', 'prefill: buildPrefill(payload)', 'remember_customer: false',
            "theme: { color: '#1a4a2e' }", 'modal: {', 'confirm_close: true', 'ondismiss: function', 'wire.paymentDismissed()', 'handler: function', 'wire.confirmRazorpayPayment('] as $expected) {
            $this->assertStringContainsString($expected, $js);
        }

        // Prefill sends name, contact (+91 form) and email when available, behind the single constant.
        $this->assertStringContainsString('var PREFILL_CONTACT_AND_EMAIL = true;', $js);
        $this->assertMatchesRegularExpression("/var prefill = \{ name: payload\.name \|\| '' \};\s*if \(PREFILL_CONTACT_AND_EMAIL\) \{.*?toInternationalContact\(payload\.contact\).*?prefill\.contact = contact;.*?prefill\.email = payload\.email;/s", $js);
        $this->assertStringContainsString("return '+91' + digits;", $js);
        preg_match('/new Razorpay\(\{(.*?)\n      \}\);/s', $js, $options);
        $this->assertNotEmpty($options[1] ?? '', 'The Razorpay options block must be found.');
        $this->assertStringNotContainsString('contact', $options[1], 'Contact only flows through buildPrefill().');

        // No compact-sheet forcing: no display/config blocks, method restrictions or UPI-only prefill.
        foreach (['config:', 'display:', 'method:', 'blocks:', 'hide:', 'prefill.method', 'vpa', 'redirect', 'callback_url'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $js);
        }
    }

    public function test_the_razorpay_payload_carries_the_customers_canonical_91_mobile(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500050');
        $second = $this->addSecondAddress($shopper, 'Prefill Area', '8 Prefill Street');

        $js = $this->openedCheckoutJs(
            $this->checkoutFor($shopper)->call('selectAddress', $second->id)->call('startPayment')->assertHasNoErrors(),
        );

        $this->assertMatchesRegularExpression('/contact\\\\+u0022:\\\\+u0022\+919876500050\\\\+u0022/', $js);
        $this->assertStringNotContainsString('9876500099', $js, 'The recipient number of the address is not the prefill contact.');
        $this->assertMatchesRegularExpression('/email\\\\+u0022:\\\\+u0022\\\\+u0022/', $js, 'No email on a WhatsApp customer: an empty value the JS ignores.');
    }

    public function test_webview_css_forces_the_razorpay_overlay_to_the_full_viewport_and_is_cache_busted_on_checkout(): void
    {
        $css = File::get(public_path('webview/css/webview.css'));

        $this->assertMatchesRegularExpression('/\.razorpay-container\s*\{[^}]*position:\s*fixed\s*!important[^}]*inset:\s*0\s*!important[^}]*width:\s*100%\s*!important[^}]*height:\s*100%\s*!important[^}]*max-width:\s*none\s*!important[^}]*z-index:\s*2147483000\s*!important/s', $css);
        $this->assertMatchesRegularExpression('/\.razorpay-container\s+iframe\.razorpay-checkout-frame\s*\{[^}]*width:\s*100%\s*!important[^}]*height:\s*100%\s*!important[^}]*max-width:\s*none\s*!important/s', $css);

        // No webview rule may shrink or transform a body-level child (the Razorpay container is one).
        foreach (File::files(public_path('webview/css')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/(^|\})\s*(body\s*>\s*\*|body\s+\*|\*)\s*\{[^}]*(max-width|width|transform|filter|zoom|contain)\s*:/', File::get($file->getPathname()), $file->getFilename());
        }

        $shopper = $this->makeShopper('Ritu', '+919876500049');
        $html = $this->actingAs($shopper['profile']->user, 'webview')->get('/w/checkout')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<link rel="stylesheet" href="[^"]*/webview/css/webview\.css\?v=\d+">#', $html);
        $this->assertSame(
            (int) filemtime(public_path('webview/css/webview.css')),
            (int) preg_replace('/^.*webview\/css\/webview\.css\?v=(\d+).*$/s', '$1', $html),
        );
    }

    public function test_webview_css_cannot_clip_or_cover_the_razorpay_overlay(): void
    {
        foreach (File::files(public_path('webview/css')) as $file) {
            // The one deliberate .razorpay-container block (full-viewport overlay) is covered by its own test.
            $css = preg_replace('/\.razorpay-container[^{]*\{[^}]*\}/', '', File::get($file->getPathname()));

            $this->assertDoesNotMatchRegularExpression('/razorpay/i', preg_replace('#/\*.*?\*/#s', '', $css), $file->getFilename());
            $this->assertDoesNotMatchRegularExpression('/(^|\})\s*(html|body)\s*\{[^}]*(transform|filter|zoom|contain|will-change|perspective)\s*:/', $css, $file->getFilename());

            preg_match_all('/z-index:\s*(\d+)/', $css, $matches);
            foreach ($matches[1] as $zIndex) {
                $this->assertLessThan(1000, (int) $zIndex, $file->getFilename().' must stay below Razorpay\'s overlay.');
            }
        }
    }

    public function test_time_slots_are_listed_like_the_storefront_with_the_first_preselected_and_the_delivery_fee(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500051');

        $component = $this->checkoutFor($shopper)
            ->assertSet('deliverySlot', DeliverySlot::checkoutOptions()[0]['value'])
            ->assertSeeHtml('data-testid="checkout-slot-grid"')
            ->assertSeeHtml('Delivery fee: <b>₹35</b>')
            ->assertDontSeeHtml('data-testid="checkout-slots-empty"');

        foreach (DeliverySlot::checkoutOptions() as $option) {
            $component->assertSeeHtml('data-testid="checkout-slot-'.$option['value'].'"')
                ->assertSee($option['label'])
                ->assertSee($option['window']);
        }

        $component->assertSee('7:00 AM – 10:00 AM')->assertSee('12:00 PM – 3:00 PM')->assertSee('4:00 PM – 7:00 PM');

        // A differently priced service area changes the shown fee.
        $second = $this->addSecondAddress($shopper, 'Fee Area', '3 Fee Street');
        $second->serviceArea->forceFill(['delivery_charge_paise' => 6000])->save();
        $component->call('selectAddress', $second->id)->assertSeeHtml('Delivery fee: <b>₹60</b>');

        // The storefront renders the very same slot set for the same customer.
        $storefront = Livewire::actingAs($shopper['profile']->user)->test(StorefrontCheckout::class);
        foreach (DeliverySlot::checkoutOptions() as $option) {
            $storefront->assertSee($option['window']);
        }
    }

    public function test_paying_without_a_valid_slot_is_rejected_and_pay_is_disabled_with_a_hint(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500052');

        foreach (['', 'midnight'] as $badSlot) {
            $component = $this->checkoutFor($shopper)
                ->set('deliverySlot', $badSlot)
                ->assertSeeHtml('data-testid="checkout-slot-hint"')
                ->call('startPayment')
                ->assertHasErrors(['deliverySlot']);

            $this->assertMatchesRegularExpression('/<button[^>]*data-testid="checkout-pay-btn"[^>]*disabled|<button[^>]*disabled[^>]*data-testid="checkout-pay-btn"/s', $component->html());
        }

        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(0, $this->razorpayOrderCounter);

        $this->checkoutFor($shopper)->assertDontSeeHtml('data-testid="checkout-slot-hint"');
    }

    public function test_changing_the_slot_or_the_date_creates_a_new_payment_attempt_with_that_snapshot(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500053');
        $component = $this->checkoutFor($shopper);

        $component->call('startPayment')->assertHasNoErrors();
        $component->call('startPayment');
        $this->assertSame(1, CheckoutPaymentAttempt::query()->count(), 'Same selection reuses the open attempt.');

        $component->call('selectDeliverySlot', DeliverySlot::Evening->value)->call('startPayment')->assertHasNoErrors();
        $this->assertSame(2, CheckoutPaymentAttempt::query()->count());
        $this->assertSame('evening', CheckoutPaymentAttempt::query()->latest('id')->firstOrFail()->delivery_slot->value);

        $component->call('selectDeliveryDate', '2026-12-24')->call('startPayment')->assertHasNoErrors();
        $latest = CheckoutPaymentAttempt::query()->latest('id')->firstOrFail();
        $this->assertSame(3, CheckoutPaymentAttempt::query()->count());
        $this->assertSame('2026-12-24', $latest->scheduled_delivery_date->toDateString());
        $this->assertSame(self::GRAND_TOTAL_PAISE, (int) $latest->amount_paise, 'Slot and date never change the server totals.');
    }

    public function test_coupon_list_shows_eligible_offers_and_use_applies_them_with_server_totals_and_a_new_attempt(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500054');
        $this->makeAutomaticOffer('NB-FRESH-W20', 'Harvest Twenty', 20000);

        $component = $this->checkoutFor($shopper)
            ->assertSeeHtml('data-testid="checkout-coupon-offers"')
            ->assertSee('Harvest Twenty')
            ->assertSee('NB-FRESH-W20')
            ->assertSee('Save ₹200')
            ->assertSeeHtml('data-testid="checkout-coupon-offer-use-NB-FRESH-W20"')
            ->assertSeeHtml('data-testid="checkout-coupon-input"')
            ->assertSeeHtml('data-testid="checkout-coupon-apply"');

        $component->call('startPayment');
        $this->assertSame(self::GRAND_TOTAL_PAISE, (int) CheckoutPaymentAttempt::query()->sole()->amount_paise);

        $component->call('useAutomaticOffer', 'NB-FRESH-W20')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-testid="checkout-coupon-applied"')
            ->assertSeeHtml('data-testid="checkout-coupon-remove"')
            ->assertDontSeeHtml('data-testid="checkout-coupon-offer-use-NB-FRESH-W20"')
            ->assertSeeHtml('<dd data-testid="checkout-grand-total">₹1,035</dd>');

        $component->call('startPayment')->assertHasNoErrors();
        $this->assertSame(2, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(self::GRAND_TOTAL_PAISE - 20000, (int) CheckoutPaymentAttempt::query()->latest('id')->firstOrFail()->amount_paise);

        $component->call('useAutomaticOffer', 'NB-FRESH-W20')->assertSee('Offer already applied');

        $component->call('removeCoupon')
            ->assertDontSeeHtml('data-testid="checkout-coupon-applied"')
            ->assertSeeHtml('data-testid="checkout-coupon-offer-use-NB-FRESH-W20"')
            ->assertSeeHtml('<dd data-testid="checkout-grand-total">₹1,235</dd>');
    }

    public function test_invalid_and_ineligible_coupons_are_rejected_with_a_clear_message_and_change_nothing(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500055');
        Coupon::factory()->fixed(5000)->create([
            'code' => 'DORMANT50',
            'application_mode' => CouponApplicationMode::Manual,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
            'is_active' => false,
        ]);

        $component = $this->checkoutFor($shopper);

        foreach (['NOPE123', 'DORMANT50'] as $code) {
            $component->set('couponCodeInput', $code)
                ->call('applyCoupon')
                ->assertHasErrors(['couponCodeInput'])
                ->assertSeeHtml('data-testid="checkout-coupon-error"')
                ->assertDontSeeHtml('data-testid="checkout-coupon-applied"');
        }

        $component->call('useAutomaticOffer', 'NB-FRESH-GONE')->assertHasErrors(['couponCodeInput']);
        $component->set('couponCodeInput', '')->call('applyCoupon')->assertHasErrors(['couponCodeInput']);

        $this->assertNull(session(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_KEY));
        $component->call('startPayment');
        $this->assertSame(self::GRAND_TOTAL_PAISE, (int) CheckoutPaymentAttempt::query()->sole()->amount_paise);
    }

    public function test_the_created_order_carries_the_chosen_date_slot_instructions_coupon_and_address(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500056');
        $second = $this->addSecondAddress($shopper, 'Order Area', '5 Order Street');
        $coupon = $this->makeAutomaticOffer('NB-FRESH-ORD20', 'Order Twenty', 20000);

        $component = $this->checkoutFor($shopper)
            ->call('selectAddress', $second->id)
            ->call('selectDeliveryDate', '2026-12-24')
            ->call('selectDeliverySlot', DeliverySlot::Evening->value)
            ->set('deliveryInstructions', 'Ring the bell twice')
            ->call('useAutomaticOffer', 'NB-FRESH-ORD20')
            ->call('startPayment')
            ->assertHasNoErrors();

        $attempt = CheckoutPaymentAttempt::query()->sole();
        $expectedPayable = self::ITEM_PAISE - 20000 + self::DELIVERY_PAISE;
        $this->assertSame($expectedPayable, (int) $attempt->amount_paise);
        $this->assertSame($second->id, (int) $attempt->customer_address_id);
        $this->assertSame('Ring the bell twice', $attempt->delivery_instructions);

        $razorpayOrderId = (string) $attempt->razorpay_order_id;
        $this->registerRemotePayment('pay_slots', $razorpayOrderId, $expectedPayable);
        $component->call('confirmRazorpayPayment', 'pay_slots', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_slots'));

        $order = Order::query()->sole();
        $this->assertSame('2026-12-24', $order->scheduled_delivery_date->toDateString());
        $this->assertSame('evening', $order->delivery_slot instanceof DeliverySlot ? $order->delivery_slot->value : (string) $order->delivery_slot);
        $this->assertSame('Ring the bell twice', $order->delivery_instructions);
        $this->assertSame(20000, (int) $order->coupon_discount_paise);
        $this->assertSame('NB-FRESH-ORD20', $order->applied_coupon_code_snapshot);
        $this->assertSame($coupon->id, (int) $order->applied_coupon_id);
        $this->assertSame($expectedPayable, (int) $order->payable_amount_paise);
    }

    public function test_another_customers_address_and_coupon_selection_are_never_used(): void
    {
        $shopper = $this->makeShopper('Ritu', '+919876500057');
        $other = $this->makeShopper('Chitra', '+919876500058');

        $this->checkoutFor($shopper)
            ->set('customerAddressId', $other['address']->id)
            ->assertDontSee('Chitra')
            ->call('startPayment')
            ->assertHasNoErrors();

        $attempt = CheckoutPaymentAttempt::query()->sole();
        $this->assertSame($shopper['address']->id, (int) $attempt->customer_address_id);
        $this->assertSame($shopper['profile']->id, (int) $attempt->customer_profile_id);
    }

    private function makeAutomaticOffer(string $code, string $title, int $paise): Coupon
    {
        return Coupon::factory()->automatic()->fixed($paise)->create([
            'code' => $code,
            'title' => $title,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
            'is_active' => true,
        ]);
    }

    public function test_webview_scripts_never_use_browser_storage(): void
    {
        foreach (File::files(public_path('webview/js')) as $file) {
            if ($file->getFilename() === 'cashback-popup.js') {
                // The one deliberate exception: it remembers "popup already shown" per order, and every storage call is guarded.
                $script = File::get($file->getPathname());
                $this->assertSame(substr_count($script, 'window.localStorage.'), substr_count($script, 'try {'), 'Each localStorage call must sit in a try/catch.');

                continue;
            }

            $this->assertDoesNotMatchRegularExpression(
                '/\b(localStorage|sessionStorage)\b/',
                File::get($file->getPathname()),
                $file->getFilename().' must not use browser storage.',
            );
        }
    }

    /**
     * @param  array{profile: CustomerProfile, address: CustomerAddress}  $shopper
     */
    private function addSecondAddress(array $shopper, string $areaName, string $line1): CustomerAddress
    {
        $city = City::query()->where('name', 'Bengaluru')->firstOrFail();
        $area = Area::query()->create(['city_id' => $city->id, 'name' => $areaName, 'is_active' => true]);
        $serviceArea = ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '56'.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'delivery_charge_paise' => self::DELIVERY_PAISE,
            'is_active' => true,
        ])->fresh(['area.city']);

        return CustomerAddress::query()->create([
            'customer_profile_id' => $shopper['profile']->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Second Recipient',
            'recipient_mobile' => '9876500099',
            'address_line_1' => $line1,
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'pincode' => $serviceArea->pincode,
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, array{0: ?string, 1: OrderPaymentMethod, 2: string}>
     */
    public static function razorpayMethods(): array
    {
        return [
            'card' => ['card', OrderPaymentMethod::Card, 'Card'],
            'upi' => ['upi', OrderPaymentMethod::Upi, 'UPI'],
            'netbanking' => ['netbanking', OrderPaymentMethod::Netbanking, 'Netbanking'],
            'wallet' => ['wallet', OrderPaymentMethod::Wallet, 'Wallet'],
            'unsupported method falls back to online' => ['paylater', OrderPaymentMethod::Online, 'Online payment'],
            'missing method falls back to online' => [null, OrderPaymentMethod::Online, 'Online payment'],
        ];
    }

    #[DataProvider('razorpayMethods')]
    public function test_the_real_razorpay_method_from_the_verified_payment_is_stored_via_callback(?string $razorpayMethod, OrderPaymentMethod $expected, string $label): void
    {
        $shopper = $this->makeShopper('Rani', '+919876500018');
        $component = $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;

        $this->assertSame(OrderPaymentMethod::Online, $attempt->payment_method, 'The webview does not guess a method before Razorpay reports it.');

        $this->registerRemotePayment('pay_method', $razorpayOrderId, (int) $attempt->amount_paise, 'captured', $razorpayMethod);
        $component->call('confirmRazorpayPayment', 'pay_method', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_method'));

        $this->assertStoredMethodAndLabels($expected, $label);
    }

    #[DataProvider('razorpayMethods')]
    public function test_the_real_razorpay_method_from_the_webhook_payload_is_stored(?string $razorpayMethod, OrderPaymentMethod $expected, string $label): void
    {
        $shopper = $this->makeShopper('Sana', '+919876500019');
        $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();

        $this->postWebhook('evt_method', 'payment.captured', (string) $attempt->razorpay_order_id, 'pay_method_wh', (int) $attempt->amount_paise, 'captured', $razorpayMethod)
            ->assertOk()
            ->assertJson(['status' => 'won']);

        $this->assertStoredMethodAndLabels($expected, $label);
    }

    public function test_storefront_attempts_with_a_chosen_method_keep_it_whatever_razorpay_reports(): void
    {
        $shopper = $this->makeShopper('Tara', '+919876500020');
        $attempt = app(CheckoutPaymentAttemptService::class)->initiate($shopper['profile']->user, [
            'customer_address_id' => $shopper['address']->id,
            'scheduled_delivery_date' => '2026-12-22',
            'delivery_slot' => 'morning',
            'payment_method' => 'netbanking',
            'idempotency_key' => 'main-site-method-key',
        ])['attempt'];

        $this->postWebhook('evt_main_method', 'payment.captured', (string) $attempt->razorpay_order_id, 'pay_main_method', (int) $attempt->amount_paise, 'captured', 'card')
            ->assertOk()
            ->assertJson(['status' => 'won']);

        $this->assertSame(OrderPaymentMethod::Netbanking, OrderPayment::query()->sole()->payment_method);
    }

    public function test_webview_callback_audit_entries_name_the_customer_as_the_actor(): void
    {
        $shopper = $this->makeShopper('Uma', '+919876500021');
        $customerId = (int) $shopper['profile']->user->id;
        $component = $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;

        $this->registerRemotePayment('pay_audit', $razorpayOrderId, (int) $attempt->amount_paise, 'captured', 'upi');
        $component->call('confirmRazorpayPayment', 'pay_audit', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_audit'));

        foreach (['webview.checkout.payment_started', 'checkout.payment_attempt_capture_processed', 'webview.checkout.payment_confirmed'] as $action) {
            $log = AdminAuditLog::query()->where('action', $action)->sole();
            $this->assertSame($customerId, (int) $log->actor_id, $action.' must name the customer.');
        }

        $this->assertNull(AdminAuditLog::query()->where('action', 'checkout.payment_attempt_capture_processed')->sole()->new_state['source'] ?? null);
    }

    public function test_webhook_finalized_payments_are_audited_with_the_system_source_and_no_actor(): void
    {
        $shopper = $this->makeShopper('Vani', '+919876500022');
        $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();

        $this->postWebhook('evt_audit_source', 'payment.captured', (string) $attempt->razorpay_order_id, 'pay_audit_wh', (int) $attempt->amount_paise, 'captured', 'card')
            ->assertOk()
            ->assertJson(['status' => 'won']);

        $log = AdminAuditLog::query()->where('action', 'checkout.payment_attempt_capture_processed')->sole();
        $this->assertNull($log->actor_id);
        $this->assertSame('system/razorpay-webhook', $log->new_state['source']);
        $this->assertSame('won', $log->new_state['outcome']);
    }

    public function test_audit_entries_outside_a_webview_or_webhook_context_are_unchanged(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);

        $entry = app(AuditLogger::class)->log(action: 'main.site.check', newState: ['k' => 'v']);

        $this->assertSame((int) $admin->id, (int) $entry->actor_id);
        $this->assertSame(['k' => 'v'], $entry->new_state);

        $other = User::factory()->create();
        $nested = AuditLogger::withContext(fn () => app(AuditLogger::class)->log(action: 'main.site.nested'), (int) $other->id, 'system/test');
        $this->assertSame((int) $other->id, (int) $nested->actor_id);
        $this->assertSame('system/test', $nested->new_state['source']);
        $after = app(AuditLogger::class)->log(action: 'main.site.after');
        $this->assertSame((int) $admin->id, (int) $after->actor_id);
        $this->assertNull($after->new_state);
    }

    public function test_an_amount_mismatch_capture_raises_the_admin_alert_creates_no_order_and_triggers_no_refund(): void
    {
        Event::fake([AdminOperationalAlertOccurred::class]);

        $shopper = $this->makeShopper('Wafa', '+919876500023');
        $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $paidPaise = (int) $attempt->amount_paise - 5000;

        $this->postWebhook('evt_mismatch', 'payment.captured', (string) $attempt->razorpay_order_id, 'pay_short', $paidPaise, 'captured', 'upi')
            ->assertOk()
            ->assertJson(['status' => 'mismatch']);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, OrderPayment::query()->count());
        $fresh = $attempt->fresh();
        $this->assertSame(CheckoutPaymentAttemptStatus::Failed, $fresh->status);
        $this->assertSame('amount_mismatch', $fresh->failure_code);
        $this->assertSame([], $this->refundCalls, 'A mismatch is raised to an admin; it is never refunded automatically.');

        Event::assertDispatchedTimes(AdminOperationalAlertOccurred::class, 1);
        Event::assertDispatched(
            AdminOperationalAlertOccurred::class,
            fn (AdminOperationalAlertOccurred $event): bool => $event->type === AdminNotificationType::PaymentAmountMismatch
                && $event->relatedId === $attempt->id
                && ($event->meta['captured_paise'] ?? null) === $paidPaise
                && ($event->meta['expected_paise'] ?? null) === (int) $attempt->amount_paise,
        );

        // A repeat of the same webhook neither creates an order nor raises a second refund or order.
        $this->postWebhook('evt_mismatch_2', 'payment.captured', (string) $attempt->razorpay_order_id, 'pay_short', $paidPaise, 'captured', 'upi')->assertOk();
        $this->assertSame(0, Order::query()->count());
        $this->assertSame([], $this->refundCalls);
    }

    public function test_a_limited_line_shows_the_available_quantity_and_blocks_pay_in_the_webview(): void
    {
        $shopper = $this->makeShopper('Stock One', '+919876500101');
        CartItem::query()->update(['quantity' => 5]);
        $this->limitStock('3.000');

        $checkout = $this->checkoutFor($shopper)
            ->assertSee('Only 3 kg left')
            ->assertSee(CartAvailabilityService::HINT)
            ->assertSee('Some items are not available in the quantity you chose');
        $this->assertTrue($this->isDisabled($checkout->html(), 'checkout-pay-btn'), 'Pay must be disabled.');

        Livewire::actingAs($shopper['profile']->user, 'webview')->test(WebviewCart::class)
            ->assertSee('Only 3 kg left')
            ->assertSee(CartAvailabilityService::HINT)
            ->assertSeeHtml('data-testid="cart-stock-banner"');

        // A tampered or out-of-date browser still cannot start payment.
        $this->checkoutFor($shopper)->call('startPayment');
        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(0, $this->razorpayOrderCounter);
        $this->assertSame(1, CartItem::query()->count(), 'The basket is kept.');
    }

    public function test_an_out_of_stock_line_blocks_pay_in_the_webview(): void
    {
        $shopper = $this->makeShopper('Stock Two', '+919876500102');
        $this->limitStock('0.000');

        $checkout = $this->checkoutFor($shopper)->assertSee('Out of stock')->assertSee(CartAvailabilityService::HINT);
        $this->assertTrue($this->isDisabled($checkout->html(), 'checkout-pay-btn'));

        $this->checkoutFor($shopper)->call('startPayment');
        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(0, $this->razorpayOrderCounter);
    }

    public function test_a_fully_available_cart_shows_in_stock_and_pays_in_the_webview(): void
    {
        $shopper = $this->makeShopper('Stock Three', '+919876500103');

        $checkout = $this->checkoutFor($shopper)->assertSee('In stock')->assertDontSee(CartAvailabilityService::HINT);
        $this->assertFalse($this->isDisabled($checkout->html(), 'checkout-pay-btn'));

        $checkout->call('startPayment')->assertHasNoErrors();
        $this->assertSame(1, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(1, $this->razorpayOrderCounter);
    }

    public function test_stock_exactly_equal_to_the_requested_quantity_is_allowed_in_the_webview(): void
    {
        $shopper = $this->makeShopper('Stock Four', '+919876500104');
        CartItem::query()->update(['quantity' => 5]);
        $this->limitStock('5.000');

        $checkout = $this->checkoutFor($shopper)->assertDontSee(CartAvailabilityService::HINT);
        $this->assertFalse($this->isDisabled($checkout->html(), 'checkout-pay-btn'));

        $checkout->call('startPayment')->assertHasNoErrors();
        $this->assertSame(1, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(1, $this->razorpayOrderCounter);
    }

    public function test_the_webview_stepper_and_add_to_cart_cannot_exceed_stock(): void
    {
        $shopper = $this->makeShopper('Stock Five', '+919876500105');
        $user = $shopper['profile']->user;
        $item = CartItem::query()->sole();
        $item->update(['quantity' => 3]);
        $this->limitStock('3.000');

        $cart = Livewire::actingAs($user, 'webview')->test(WebviewCart::class)->call('increase', $item->id);
        $this->assertSame(3, (int) $item->fresh()->quantity);
        $this->assertStringContainsString('Only 3 kg left', $cart->get('flashMessage'));

        try {
            app(CartService::class)->add($user, $this->product->id, $this->package->id, 1);
            $this->fail('Adding past the stock must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Only 3 kg left', $exception->getMessage());
        }

        $this->assertSame(3, (int) $item->fresh()->quantity);
    }

    public function test_a_forged_webview_payment_start_with_too_much_quantity_is_rejected_before_razorpay(): void
    {
        $shopper = $this->makeShopper('Stock Six', '+919876500106');
        $checkout = $this->checkoutFor($shopper);

        // The browser still shows a valid basket; the quantity is raised behind its back.
        CartItem::query()->update(['quantity' => 60]);

        $checkout->call('startPayment');

        $this->assertStringContainsString('Only 50 kg left', $checkout->get('paymentMessage'));
        $this->assertStringContainsString(CartAvailabilityService::HINT, $checkout->get('paymentMessage'));
        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(0, $this->razorpayOrderCounter);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1, CartItem::query()->count());
    }

    public function test_a_limited_line_shows_the_available_quantity_and_blocks_place_order_on_the_storefront(): void
    {
        $shopper = $this->makeShopper('Stock Seven', '+919876500107');
        $user = $shopper['profile']->user;
        CartItem::query()->update(['quantity' => 5]);
        $this->limitStock('3.000');

        Livewire::actingAs($user)->test(StorefrontCart::class)
            ->assertSee('Only 3 kg left')
            ->assertSee(CartAvailabilityService::HINT)
            ->assertSeeHtml('data-testid="cart-stock-banner"');

        $checkout = Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $shopper['address']->id)
            ->assertSee('Only 3 kg left')
            ->assertSee(CartAvailabilityService::HINT);
        $this->assertTrue($this->isDisabled($checkout->html(), 'checkout-place'), 'Place Order must be disabled.');

        $checkout->set('scheduledDeliveryDate', '2026-12-22')
            ->set('deliverySlot', 'morning')
            ->set('paymentMethod', OrderPaymentMethod::Upi->value)
            ->call('placeOrder')
            ->assertHasErrors(['cart']);

        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(0, $this->razorpayOrderCounter);
        $this->assertSame(1, CartItem::query()->count(), 'The basket is kept.');
    }

    public function test_the_storefront_blocks_out_of_stock_and_allows_exact_stock(): void
    {
        $shopper = $this->makeShopper('Stock Eight', '+919876500108');
        $user = $shopper['profile']->user;
        $this->limitStock('0.000');

        $checkout = Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $shopper['address']->id)
            ->assertSee('Out of stock');
        $this->assertTrue($this->isDisabled($checkout->html(), 'checkout-place'));

        CartItem::query()->update(['quantity' => 5]);
        $this->limitStock('5.000');

        $checkout = Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $shopper['address']->id)
            ->assertSee('Only 5 kg left')
            ->assertDontSee(CartAvailabilityService::HINT);
        $this->assertFalse($this->isDisabled($checkout->html(), 'checkout-place'), 'Stock equal to the quantity is allowed.');

        $checkout->set('scheduledDeliveryDate', '2026-12-22')
            ->set('deliverySlot', 'morning')
            ->set('paymentMethod', OrderPaymentMethod::Upi->value)
            ->call('placeOrder')
            ->assertHasNoErrors();

        $this->assertSame(1, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(1, $this->razorpayOrderCounter);
    }

    public function test_a_forged_storefront_payment_start_with_too_much_quantity_creates_no_attempt_and_no_razorpay_order(): void
    {
        $shopper = $this->makeShopper('Stock Nine', '+919876500109');
        CartItem::query()->update(['quantity' => 60]);

        try {
            app(CheckoutPaymentAttemptService::class)->initiate($shopper['profile']->user, [
                'customer_address_id' => $shopper['address']->id,
                'scheduled_delivery_date' => '2026-12-22',
                'delivery_slot' => 'morning',
                'payment_method' => 'upi',
                'idempotency_key' => 'forged-start-key',
            ]);
            $this->fail('A payment start for more than the stock must be rejected.');
        } catch (CartStockException $exception) {
            $this->assertStringContainsString('Only 50 kg left', $exception->getMessage());
            $this->assertStringContainsString(CartAvailabilityService::HINT, $exception->getMessage());
            $this->assertSame('limited', $exception->lines[0]['status']);
            $this->assertSame(50, $exception->lines[0]['available_units']);
            $this->assertSame(60, $exception->lines[0]['requested_units']);
        }

        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(0, $this->razorpayOrderCounter);
    }

    public function test_the_shared_check_merges_demand_across_lines_of_the_same_product(): void
    {
        $shopper = $this->makeShopper('Stock Ten', '+919876500110');
        $user = $shopper['profile']->user;
        $half = ProductPackage::create([
            'product_id' => $this->product->id,
            'quantity' => '0.500',
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 60000,
            'actual_price_paise' => 65000,
            'is_default' => false,
            'display_order' => 2,
        ]);
        $this->limitStock('5.000');

        $whole = CartItem::query()->sole();
        $whole->update(['quantity' => 4]);
        CartItem::query()->create(['cart_id' => $whole->cart_id, 'product_id' => $this->product->id, 'product_package_id' => $half->id, 'quantity' => 3]);

        $check = app(CartAvailabilityService::class)->checkForUser($user);
        $lines = array_values($check['lines']);

        $this->assertSame('ok', $lines[0]['status']);
        $this->assertSame('limited', $lines[1]['status'], '4 kg + 1.5 kg is more than the 5 kg in stock.');
        $this->assertSame(2, $lines[1]['available_units']);
        $this->assertSame('Only 1 kg left', $lines[1]['message']);
        $this->assertTrue($check['has_blocking']);

        // The stepper of the first line may not take the half-kilo line's share.
        $limit = app(CartAvailabilityService::class)->maxUnitsForLine($user, $this->product, $this->package, (int) $whole->id);
        $this->assertSame(3, $limit['max_units']);
    }

    public function test_the_check_uses_the_stock_of_the_store_the_order_would_be_reserved_at(): void
    {
        $shopper = $this->makeShopper('Stock Eleven', '+919876500111');
        $user = $shopper['profile']->user;
        CartItem::query()->update(['quantity' => 5]);

        $hub = LocalStore::query()->where('name', 'W3 Hub')->sole();
        $hub->forceFill(['auto_assign_enabled' => true])->save();
        $hub->serviceAreas()->attach($shopper['address']->service_area_id);
        $this->limitStock('3.000');

        $other = LocalStore::query()->create([
            'name' => 'W3 Other Hub',
            'store_code' => 'W3OTH01',
            'contact_person' => 'Other Lead',
            'mobile_number' => '9876500997',
            'email' => 'w3other@naatibasket.test',
            'address' => 'Other Rd',
            'city_id' => $hub->city_id,
            'area_id' => $hub->area_id,
            'is_active' => true,
        ]);
        StoreInventory::query()->create([
            'local_store_id' => $other->id,
            'product_id' => $this->product->id,
            'quantity_on_hand' => '50.000',
            'reserved_quantity' => '0.000',
            'is_active' => true,
        ]);

        $serviceArea = $shopper['address']->serviceArea;
        $checks = app(CartAvailabilityService::class);

        $this->assertFalse($checks->checkForUser($user, $serviceArea)['has_blocking'], 'Without store auto-assign the combined stock (53 kg) is used.');

        SystemSetting::query()->updateOrCreate(['key' => SystemSettingService::KEY_AUTO_ASSIGN_STORE_ENABLED], ['value' => '1']);

        $result = $checks->checkForUser($user, $serviceArea);
        $this->assertTrue($result['has_blocking'], 'The auto-assigned hub only has 3 kg, which is where payment would reserve.');
        $this->assertSame('Only 3 kg left', array_values($result['lines'])[0]['message']);

        $this->expectException(CartStockException::class);
        $checks->assertCartPayable($user, $serviceArea);
    }

    public function test_stock_that_vanishes_after_the_check_still_refunds_and_leaves_a_visible_admin_record(): void
    {
        Event::fake([AdminOperationalAlertOccurred::class]);

        $shopper = $this->makeShopper('Stock Twelve', '+919876500112');
        $component = $this->checkoutFor($shopper)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;
        $this->registerRemotePayment('pay_race', $razorpayOrderId, (int) $attempt->amount_paise);

        $this->limitStock('0.000');

        $component->call('confirmRazorpayPayment', 'pay_race', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_race'));

        $this->assertSame(0, Order::query()->count());
        $failed = $attempt->fresh();
        $this->assertSame(CheckoutPaymentAttemptStatus::Failed, $failed->status);
        $this->assertStringStartsWith('Insufficient stock after payment', (string) $failed->failure_message);
        $this->assertSame('processed', $failed->gateway_response_snapshot['unfulfilled_refund']['status']);
        $this->assertCount(1, $this->refundCalls);

        Event::assertDispatched(
            AdminOperationalAlertOccurred::class,
            fn (AdminOperationalAlertOccurred $event): bool => $event->type === AdminNotificationType::PaymentAmountMismatch
                && $event->relatedId === $attempt->id
                && str_contains($event->message, 'Insufficient stock after payment'),
        );
    }

    /**
     * A coupon the customer may use once, shown as an available offer or entered by code.
     */
    private function makeOnceOnlyCoupon(string $code, int $paise, bool $automatic = true): Coupon
    {
        $factory = $automatic ? Coupon::factory()->automatic()->fixed($paise) : Coupon::factory()->fixed($paise);

        return $factory->create([
            'code' => $code,
            'title' => 'Fresh '.$code,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
            'application_mode' => $automatic ? CouponApplicationMode::Automatic : CouponApplicationMode::Manual,
            'per_customer_limit' => 1,
            'is_active' => true,
        ]);
    }

    /**
     * Records one redeemed use of the coupon for the customer through the real redemption service.
     */
    private function useUpCoupon(Coupon $coupon, CustomerProfile $profile): void
    {
        $redemptions = app(CouponRedemptionService::class);
        $claim = $redemptions->reserve($coupon, $profile, 'seed-'.$coupon->id.'-'.$profile->id.'-'.uniqid(), [
            'eligible_subtotal_paise' => self::ITEM_PAISE,
            'non_eligible_subtotal_paise' => 0,
            'main_discount_paise' => 1000,
            'alternative_discount_paise' => 0,
            'total_discount_paise' => 1000,
        ]);
        $redemptions->redeem($claim);
    }

    /**
     * @param  array{profile: CustomerProfile, address: CustomerAddress}  $shopper
     */
    private function storefrontCheckoutFor(array $shopper): Testable
    {
        return Livewire::actingAs($shopper['profile']->user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $shopper['address']->id)
            ->set('scheduledDeliveryDate', '2026-12-22')
            ->set('deliverySlot', 'morning')
            ->set('paymentMethod', OrderPaymentMethod::Upi->value);
    }

    public function test_webview_a_coupon_at_its_per_customer_limit_has_no_use_button_and_cannot_be_applied(): void
    {
        $shopper = $this->makeShopper('Coupon One', '+919876500201');
        $offer = $this->makeOnceOnlyCoupon('NB-FRESH-UX150', 15000);
        $manual = $this->makeOnceOnlyCoupon('ONCE-MANUAL', 15000, automatic: false);
        $this->useUpCoupon($offer, $shopper['profile']);
        $this->useUpCoupon($manual, $shopper['profile']);

        $component = $this->checkoutFor($shopper)
            ->assertSeeHtml('data-testid="checkout-coupon-offer-NB-FRESH-UX150"')
            ->assertSeeHtml('data-testid="checkout-coupon-offer-status-NB-FRESH-UX150"')
            ->assertSee('Already used')
            ->assertDontSeeHtml('data-testid="checkout-coupon-offer-use-NB-FRESH-UX150"');

        $component->call('useAutomaticOffer', 'NB-FRESH-UX150')
            ->assertHasErrors(['couponCodeInput'])
            ->assertSee('Coupon NB-FRESH-UX150 was already used the maximum number of times.')
            ->assertDontSeeHtml('data-testid="checkout-coupon-applied"');

        $component->set('couponCodeInput', 'once-manual')->call('applyCoupon')
            ->assertHasErrors(['couponCodeInput'])
            ->assertSee('Coupon ONCE-MANUAL was already used the maximum number of times.');

        $this->assertNull(session(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_KEY));
        $component->assertSeeHtml('<dd data-testid="checkout-grand-total">₹1,235</dd>');
    }

    public function test_storefront_a_coupon_at_its_per_customer_limit_has_no_use_button_and_cannot_be_applied(): void
    {
        $shopper = $this->makeShopper('Coupon Two', '+919876500202');
        $offer = $this->makeOnceOnlyCoupon('NB-FRESH-UX150', 15000);
        $manual = $this->makeOnceOnlyCoupon('ONCE-MANUAL', 15000, automatic: false);
        $this->useUpCoupon($offer, $shopper['profile']);
        $this->useUpCoupon($manual, $shopper['profile']);

        $component = $this->storefrontCheckoutFor($shopper)
            ->assertSeeHtml('data-testid="checkout-coupon-offer-status-NB-FRESH-UX150"')
            ->assertSee('Already used')
            ->assertDontSeeHtml('data-testid="checkout-coupon-offer-use-NB-FRESH-UX150"');

        $component->call('useAutomaticOffer', 'NB-FRESH-UX150')
            ->assertHasErrors(['couponCodeInput'])
            ->assertSee('Coupon NB-FRESH-UX150 was already used the maximum number of times.');

        $component->set('couponCodeInput', 'ONCE-MANUAL')->call('applyCoupon')
            ->assertHasErrors(['couponCodeInput'])
            ->assertSee('Coupon ONCE-MANUAL was already used the maximum number of times.');

        $this->assertSame('', $component->get('appliedCouponCode'));
    }

    public function test_webview_an_applied_coupon_that_becomes_invalid_is_removed_and_pay_is_blocked_with_the_message(): void
    {
        $shopper = $this->makeShopper('Coupon Three', '+919876500203');
        $coupon = $this->makeOnceOnlyCoupon('NB-FRESH-UX150', 15000);

        $component = $this->checkoutFor($shopper)
            ->call('useAutomaticOffer', 'NB-FRESH-UX150')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-testid="checkout-coupon-applied"')
            ->assertSeeHtml('<dd data-testid="checkout-grand-total">₹1,085</dd>');

        // The browser still shows the coupon; it is used up behind its back (another tab or device).
        $this->useUpCoupon($coupon, $shopper['profile']);

        $component->call('startPayment');

        $this->assertStringContainsString('Coupon NB-FRESH-UX150 was already used the maximum number of times.', $component->get('paymentMessage'));
        $this->assertNull(session(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_KEY));
        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(0, $this->razorpayOrderCounter);
        $this->assertSame(1, CartItem::query()->count(), 'The cart is kept.');
        $component->assertDontSeeHtml('data-testid="checkout-coupon-applied"')
            ->assertSeeHtml('<dd data-testid="checkout-grand-total">₹1,235</dd>')
            ->assertSee('Coupon NB-FRESH-UX150 was already used the maximum number of times.');

        // After the customer has seen the recomputed total, paying works at the full price.
        $component->call('startPayment')->assertHasNoErrors();
        $this->assertSame(self::GRAND_TOTAL_PAISE, (int) CheckoutPaymentAttempt::query()->sole()->amount_paise);
    }

    public function test_storefront_an_applied_coupon_that_becomes_invalid_is_removed_and_pay_is_blocked_with_the_message(): void
    {
        $shopper = $this->makeShopper('Coupon Four', '+919876500204');
        $coupon = $this->makeOnceOnlyCoupon('NB-FRESH-UX150', 15000);

        $component = $this->storefrontCheckoutFor($shopper)->call('useAutomaticOffer', 'NB-FRESH-UX150');
        $this->assertSame('NB-FRESH-UX150', $component->get('appliedCouponCode'));

        $this->useUpCoupon($coupon, $shopper['profile']);

        $component->call('placeOrder');

        $this->assertSame('', $component->get('appliedCouponCode'));
        $this->assertStringContainsString('Coupon NB-FRESH-UX150 was already used the maximum number of times.', $component->get('paymentMessage'));
        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(0, $this->razorpayOrderCounter);
        $this->assertSame(1, CartItem::query()->count());

        $component->call('placeOrder')->assertHasNoErrors();
        $this->assertSame(self::GRAND_TOTAL_PAISE, (int) CheckoutPaymentAttempt::query()->sole()->amount_paise);
    }

    public function test_a_forged_payment_start_with_an_exhausted_coupon_creates_no_attempt_and_no_razorpay_order(): void
    {
        $shopper = $this->makeShopper('Coupon Five', '+919876500205');
        $coupon = $this->makeOnceOnlyCoupon('NB-FRESH-UX150', 15000, automatic: false);
        $this->useUpCoupon($coupon, $shopper['profile']);
        $user = $shopper['profile']->user;

        $payload = [
            'customer_address_id' => $shopper['address']->id,
            'scheduled_delivery_date' => '2026-12-22',
            'delivery_slot' => 'morning',
            'payment_method' => 'upi',
            'idempotency_key' => 'forged-coupon-key',
            'coupon_code' => 'NB-FRESH-UX150',
        ];

        foreach (['storefront' => fn () => app(CheckoutPaymentAttemptService::class)->initiate($user, $payload),
            'webview' => fn () => app(WebviewCheckoutPaymentService::class)->start($user, $payload)] as $channel => $start) {
            try {
                $start();
                $this->fail('A payment start with an exhausted coupon must be rejected ('.$channel.').');
            } catch (ValidationException $exception) {
                $this->assertSame(
                    'Coupon NB-FRESH-UX150 was already used the maximum number of times.',
                    $exception->errors()['coupon'][0],
                );
            }
        }

        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(0, $this->razorpayOrderCounter);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_expired_usage_capped_and_below_minimum_coupons_are_rejected_before_payment(): void
    {
        $shopper = $this->makeShopper('Coupon Six', '+919876500206');
        $other = $this->makeShopper('Coupon Six B', '+919876500207');

        Coupon::factory()->fixed(5000)->create([
            'code' => 'EXPIRED50',
            'application_mode' => CouponApplicationMode::Manual,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDay(),
        ]);
        $capped = Coupon::factory()->fixed(5000)->create([
            'code' => 'CAPPED50',
            'application_mode' => CouponApplicationMode::Manual,
            'global_redemption_limit' => 1,
        ]);
        $this->useUpCoupon($capped, $other['profile']);
        Coupon::factory()->fixed(5000)->create([
            'code' => 'MINIMUM50',
            'application_mode' => CouponApplicationMode::Manual,
            'minimum_order_value_paise' => self::ITEM_PAISE * 10,
        ]);

        $component = $this->checkoutFor($shopper);
        foreach (['EXPIRED50', 'CAPPED50', 'MINIMUM50'] as $code) {
            $component->set('couponCodeInput', $code)->call('applyCoupon')->assertHasErrors(['couponCodeInput']);

            try {
                app(CheckoutPaymentAttemptService::class)->initiate($shopper['profile']->user, [
                    'customer_address_id' => $shopper['address']->id,
                    'scheduled_delivery_date' => '2026-12-22',
                    'delivery_slot' => 'morning',
                    'payment_method' => 'upi',
                    'idempotency_key' => 'forged-'.$code,
                    'coupon_code' => $code,
                ]);
                $this->fail($code.' must be rejected before payment.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('coupon', $exception->errors(), $code);
            }
        }

        $this->assertNull(session(WhatsappOrderLinkService::SESSION_CHECKOUT_COUPON_KEY));
        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
        $this->assertSame(0, $this->razorpayOrderCounter);
    }

    public function test_the_shared_validation_reports_the_same_rules_order_creation_enforces(): void
    {
        $shopper = $this->makeShopper('Coupon Seven', '+919876500208');
        $user = $shopper['profile']->user;
        $promotions = app(StorefrontCartPromotionService::class);

        $daily = Coupon::factory()->fixed(5000)->create([
            'code' => 'DAILY50',
            'application_mode' => CouponApplicationMode::Manual,
            'daily_per_customer_limit' => 1,
        ]);
        $cooldown = Coupon::factory()->fixed(5000)->create([
            'code' => 'COOL50',
            'application_mode' => CouponApplicationMode::Manual,
            'cooldown_enabled' => true,
            'cooldown_value' => 60,
            'cooldown_unit' => 'minutes',
        ]);

        $this->assertTrue($promotions->validateCouponForUser($user, 'DAILY50')['ok']);
        $this->assertTrue($promotions->validateCouponForUser($user, 'COOL50')['ok']);

        $this->useUpCoupon($daily, $shopper['profile']);
        $this->useUpCoupon($cooldown, $shopper['profile']);

        $this->assertStringContainsString('maximum number of times today', (string) $promotions->validateCouponForUser($user, 'DAILY50')['message']);
        $this->assertStringContainsString('not available again yet', (string) $promotions->validateCouponForUser($user, 'COOL50')['message']);
        $this->assertSame('Enter a coupon code to apply.', $promotions->validateCouponForUser($user, '  ')['message']);
        $this->assertSame('This coupon is not valid for the current cart.', $promotions->validateCouponForUser($user, 'NOPE')['message']);

        // The same coupon the check rejects is the one reserve() refuses.
        $this->expectException(ValidationException::class);
        app(CouponRedemptionService::class)->reserve($daily, $shopper['profile'], 'reserve-after-check', [
            'eligible_subtotal_paise' => self::ITEM_PAISE,
            'non_eligible_subtotal_paise' => 0,
            'main_discount_paise' => 5000,
            'alternative_discount_paise' => 0,
            'total_discount_paise' => 5000,
        ]);
    }

    public function test_a_valid_coupon_still_works_end_to_end_and_is_then_used_up(): void
    {
        $shopper = $this->makeShopper('Coupon Eight', '+919876500209');
        $coupon = $this->makeOnceOnlyCoupon('NB-FRESH-UX150', 15000);

        $component = $this->checkoutFor($shopper)
            ->call('useAutomaticOffer', 'NB-FRESH-UX150')
            ->assertHasNoErrors()
            ->call('startPayment')
            ->assertHasNoErrors();

        $attempt = CheckoutPaymentAttempt::query()->sole();
        $payable = self::GRAND_TOTAL_PAISE - 15000;
        $this->assertSame($payable, (int) $attempt->amount_paise);

        $razorpayOrderId = (string) $attempt->razorpay_order_id;
        $this->registerRemotePayment('pay_valid_coupon', $razorpayOrderId, $payable);
        $component->call('confirmRazorpayPayment', 'pay_valid_coupon', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_valid_coupon'));

        $order = Order::query()->sole();
        $this->assertSame(15000, (int) $order->coupon_discount_paise);
        $this->assertSame($payable, (int) $order->payable_amount_paise);
        $this->assertSame(1, CouponRedemption::query()->where('coupon_id', $coupon->id)->where('status', CouponRedemptionStatus::Redeemed->value)->count());

        $violation = app(CouponRedemptionService::class)->customerViolation($coupon, $shopper['profile']);
        $this->assertSame(CouponRedemptionService::VIOLATION_PER_CUSTOMER_LIMIT, $violation['code']);
    }

    public function test_the_post_payment_refund_path_still_works_if_the_coupon_becomes_invalid_after_the_pay_time_check(): void
    {
        $shopper = $this->makeShopper('Coupon Nine', '+919876500210');
        $coupon = $this->makeOnceOnlyCoupon('NB-FRESH-UX150', 15000);

        $component = $this->checkoutFor($shopper)
            ->call('useAutomaticOffer', 'NB-FRESH-UX150')
            ->call('startPayment')
            ->assertHasNoErrors();

        $attempt = CheckoutPaymentAttempt::query()->sole();
        $paid = self::GRAND_TOTAL_PAISE - 15000;
        $this->assertSame($paid, (int) $attempt->amount_paise);

        // Passed the pay-time check, then the coupon is used up before the payment is confirmed.
        $this->useUpCoupon($coupon, $shopper['profile']);

        $razorpayOrderId = (string) $attempt->razorpay_order_id;
        $this->registerRemotePayment('pay_late_coupon', $razorpayOrderId, $paid);
        $component->call('confirmRazorpayPayment', 'pay_late_coupon', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_late_coupon'));

        // The order is voided (never paid), the captured amount is refunded once and the coupon is not consumed twice.
        $order = Order::query()->sole();
        $this->assertSame('cancelled', $order->order_status->value);
        $this->assertSame('refunded', $order->payment_status->value);
        $this->assertSame(CheckoutPaymentAttemptService::FAILURE_PAYABLE_AMOUNT_CHANGED, $attempt->fresh()->failure_code);
        $this->assertCount(1, $this->refundCalls, 'The captured money is refunded.');
        $this->assertSame($paid, $this->refundCalls[0]['amount']);
        $this->assertSame(0, CouponRedemption::query()->where('coupon_id', $coupon->id)->where('status', CouponRedemptionStatus::Pending->value)->count());
        $this->assertSame(1, CouponRedemption::query()->where('coupon_id', $coupon->id)->where('status', CouponRedemptionStatus::Redeemed->value)->count(), 'Only the earlier use stays redeemed.');
    }

    public function test_the_webview_coupon_row_css_cannot_overflow_a_narrow_card(): void
    {
        $css = (string) file_get_contents(public_path('webview/css/checkout-pages.css'));

        $this->assertMatchesRegularExpression('/\.page-checkout \.coupon-row input \{[^}]*flex: 1 1 0;[^}]*width: 0;[^}]*min-width: 0;/s', $css);
        $this->assertMatchesRegularExpression('/\.page-checkout \.coupon-row \.btn \{[^}]*flex: 0 0 5\.5rem;[^}]*height: 2\.5rem;/s', $css);
        $this->assertMatchesRegularExpression('/\.page-checkout \.checkout-layout > \.stack \{[^}]*grid-template-columns: minmax\(0, 1fr\);/s', $css);
        $this->assertMatchesRegularExpression('/\.page-checkout \.coupon-offer \{[^}]*min-width: 0;/s', $css);

        foreach (['.coupon-row {', '.coupon-row input {', '.coupon-offer {'] as $needle) {
            $start = strpos($css, $needle);
            $this->assertNotFalse($start, $needle);
            $block = substr($css, $start, (int) strpos($css, '}', $start) - $start);
            $this->assertDoesNotMatchRegularExpression('/(?<![-\w])(width|min-width):\s*\d{3,}px/', $block, 'No fixed pixel widths in '.$needle);
        }
    }

    private function makeBasket(string $name, array $overrides = []): WeeklyBasket
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        return app(WeeklyBasketService::class)->createBasket($admin, array_merge([
            'name' => $name,
            'description' => 'Fresh for the week',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'mrp_paise' => 130000,
            'selling_price_paise' => 100000,
            'prices_manual' => true,
            'items' => [['product_id' => $this->product->id, 'product_package_id' => $this->package->id, 'quantity' => 1]],
        ], $overrides));
    }

    public function test_the_webview_shop_lists_active_weekly_baskets_and_not_inactive_expired_or_future_ones(): void
    {
        $shopper = $this->makeShopper('Basket One', '+919876500211');
        $active = $this->makeBasket('Harvest Week Basket');
        $this->makeBasket('Switched Off Basket', ['is_active' => false]);
        $this->makeBasket('Expired Basket', ['starts_at' => now()->subDays(3), 'ends_at' => now()->subHour()]);
        $this->makeBasket('Future Basket', ['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);

        Livewire::actingAs($shopper['profile']->user, 'webview')->test(WebviewShop::class)
            ->assertSeeHtml('data-testid="weekly-baskets"')
            ->assertSeeHtml('data-testid="basket-card-'.$active->id.'"')
            ->assertSee('Harvest Week Basket')
            ->assertSee('₹1,000')
            ->assertSee('₹1,300')
            ->assertSee('Save ₹300')
            ->assertSee('Valid till 22 Dec')
            ->assertSeeHtml('data-testid="basket-card-includes-'.$active->id.'"')
            ->assertSee('W3 Basmati')
            ->assertDontSee('Switched Off Basket')
            ->assertDontSee('Expired Basket')
            ->assertDontSee('Future Basket');
    }

    public function test_the_webview_shop_marks_an_out_of_stock_basket_and_adding_a_basket_respects_stock(): void
    {
        $shopper = $this->makeShopper('Basket Two', '+919876500212');
        $basket = $this->makeBasket('Stock Week Basket');
        $shop = Livewire::actingAs($shopper['profile']->user, 'webview')->test(WebviewShop::class);

        // The cart already holds one kg; only one kg exists, so the basket's own kg cannot be added.
        $this->limitStock('1.000');
        $shop->call('addBasket', $basket->id)->assertDispatched('webview-toast');
        $this->assertSame(0, CartWeeklyBasketLine::query()->count());

        $this->limitStock('0.000');
        Livewire::actingAs($shopper['profile']->user, 'webview')->test(WebviewShop::class)
            ->assertSee('Out of Stock')
            ->assertDontSeeHtml('data-testid="basket-card-add-'.$basket->id.'"');
    }

    public function test_basket_totals_match_between_the_shop_the_cart_and_the_checkout_and_the_payment_amount(): void
    {
        $shopper = $this->makeShopper('Basket Three', '+919876500213');
        $basket = $this->makeBasket('Totals Week Basket');
        $user = $shopper['profile']->user;

        $shop = Livewire::actingAs($user, 'webview')->test(WebviewShop::class)
            ->call('addBasket', $basket->id)
            ->assertSeeHtml('data-testid="basket-card-increase-'.$basket->id.'"')
            ->assertSeeHtml('data-testid="basket-card-decrease-'.$basket->id.'"')
            ->assertSeeHtml('<b data-testid="bar-total">₹2,235</b>');

        $line = CartWeeklyBasketLine::query()->sole();
        $this->assertSame(1, (int) $line->quantity);

        $shop->call('increaseBasket', $line->id);
        $this->assertSame(2, (int) $line->fresh()->quantity);
        $shop->call('decreaseBasket', $line->id);
        $this->assertSame(1, (int) $line->fresh()->quantity);

        Livewire::actingAs($user, 'webview')->test(WebviewCart::class)
            ->assertSee('Totals Week Basket')
            ->assertSeeHtml('<b data-testid="cart-total-amount">₹2,235</b>');

        $this->checkoutFor($shopper)
            ->assertSee('Totals Week Basket')
            ->assertSeeHtml('<dd data-testid="checkout-grand-total">₹2,235</dd>')
            ->call('startPayment')
            ->assertHasNoErrors();

        $this->assertSame(220000 + self::DELIVERY_PAISE, (int) CheckoutPaymentAttempt::query()->sole()->amount_paise);

        $shop->call('decreaseBasket', $line->id);
        $this->assertSame(0, CartWeeklyBasketLine::query()->count());
    }

    private function limitStock(string $onHand): void
    {
        StoreInventory::query()->where('product_id', $this->product->id)->update(['quantity_on_hand' => $onHand]);
    }

    private function isDisabled(string $html, string $testId): bool
    {
        $pattern = '/<button[^>]*data-testid="'.$testId.'"[^>]*\sdisabled(?=[\s>])|<button[^>]*\sdisabled(?=[\s>])[^>]*data-testid="'.$testId.'"/s';

        return preg_match($pattern, $html) === 1;
    }

    private function assertStoredMethodAndLabels(OrderPaymentMethod $expected, string $label): void
    {
        $order = Order::query()->sole();
        $payment = OrderPayment::query()->where('order_id', $order->id)->sole();

        $this->assertSame($expected, $payment->payment_method);
        $this->assertSame($expected, CheckoutPaymentAttempt::query()->sole()->payment_method);
        $this->assertSame($label, $payment->payment_method->label(), 'Admin order and payment screens use the enum label.');
        $this->assertSame($label, StorefrontOrders::paymentMethodLabel($order->load('payments')), 'The storefront order page uses the same label.');
    }

    private function fakeExternalServices(): void
    {
        Http::fake(function (Request $request): PromiseInterface {
            $url = $request->url();
            $path = ltrim((string) parse_url($url, PHP_URL_PATH), '/');

            if (str_contains($url, 'razorpay.test')) {
                if ($request->method() === 'POST' && str_ends_with($url, '/orders')) {
                    $this->razorpayOrderCounter++;

                    return Http::response([
                        'id' => 'order_wv_'.$this->razorpayOrderCounter,
                        'amount' => (int) $request['amount'],
                        'currency' => 'INR',
                    ]);
                }

                if ($request->method() === 'POST' && str_contains($url, '/refund')) {
                    $this->refundCalls[] = [
                        'path' => preg_replace('#^v1/#', '', $path),
                        'amount' => (int) $request['amount'],
                    ];

                    return Http::response(['id' => 'rfnd_test', 'status' => 'processed']);
                }

                if ($request->method() === 'GET' && str_contains($url, '/payments/')) {
                    $paymentId = basename($path);
                    $remote = $this->remotePayments[$paymentId] ?? null;

                    if ($remote === null) {
                        return Http::response(['error' => 'not found'], 404);
                    }

                    return Http::response(array_filter([
                        'id' => $paymentId,
                        'order_id' => $remote['order_id'],
                        'amount' => $remote['amount'],
                        'currency' => 'INR',
                        'status' => $remote['status'],
                        'method' => $remote['method'] ?? null,
                    ], fn (mixed $value): bool => $value !== null));
                }
            }

            if (str_contains($url, 'whatsjet.test')) {
                $this->whatsJetCalls[] = $request->data();

                return match ($this->whatsJetMode) {
                    'failed' => Http::response(['result' => 'failed', 'message' => 'Outside the 24 hour window.'], 200),
                    'down' => Http::response('Service unavailable', 503),
                    default => Http::response(['result' => 'success']),
                };
            }

            return Http::response(['error' => 'unexpected request'], 500);
        });
        Http::preventStrayRequests();
    }

    private function registerRemotePayment(string $paymentId, string $razorpayOrderId, int $amount, string $status = 'captured', ?string $method = null): void
    {
        $this->remotePayments[$paymentId] = ['order_id' => $razorpayOrderId, 'amount' => $amount, 'status' => $status, 'method' => $method];
    }

    private function signature(string $razorpayOrderId, string $paymentId): string
    {
        return hash_hmac('sha256', $razorpayOrderId.'|'.$paymentId, self::KEY_SECRET);
    }

    private function postWebhook(string $eventId, string $event, string $razorpayOrderId, string $paymentId, int $amount, string $status = 'captured', ?string $method = null): TestResponse
    {
        // The webhook is a separate server request: it never inherits the webview default guard of a prior test call.
        $this->app['auth']->shouldUse('web');

        $raw = json_encode([
            'event' => $event,
            'payload' => ['payment' => ['entity' => array_filter([
                'id' => $paymentId,
                'order_id' => $razorpayOrderId,
                'amount' => $amount,
                'currency' => 'INR',
                'status' => $status,
                'method' => $method,
            ], fn (mixed $value): bool => $value !== null)]],
        ], JSON_THROW_ON_ERROR);

        return $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $raw, self::WEBHOOK_SECRET),
            'HTTP_X_RAZORPAY_EVENT_ID' => $eventId,
        ], $raw);
    }

    public function test_wallet_partial_payment_charges_the_remainder_and_debits_once_at_finalize(): void
    {
        $this->setMinimumOrderValue(0);
        $shopper = $this->makeShopper('Wallet Partial', '+919876500601');
        $user = $shopper['profile']->user;
        app(WalletService::class)->credit($user, 50000, WalletTransactionSource::AdminAdjustment, 'seed-partial', 'Seed');

        $component = $this->checkoutFor($shopper)->set('useWallet', true)->call('startPayment')->assertHasNoErrors();
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;

        $this->assertSame(self::GRAND_TOTAL_PAISE - 50000, (int) $attempt->amount_paise);
        $this->assertSame(50000, (int) $attempt->wallet_paise);
        $this->assertSame(50000, app(WalletService::class)->balancePaise($user), 'Nothing is debited before the payment is finalized.');

        $this->registerRemotePayment('pay_wallet_part', $razorpayOrderId, (int) $attempt->amount_paise);
        $component->call('confirmRazorpayPayment', 'pay_wallet_part', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_wallet_part'))
            ->assertRedirect(route('whatsapp.webview.order-confirmation', ['publicReference' => $attempt->public_reference]));

        $order = Order::query()->sole();
        $this->assertSame(self::GRAND_TOTAL_PAISE, (int) $order->payable_amount_paise);
        $this->assertSame(50000, (int) $order->wallet_paise);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(0, app(WalletService::class)->balancePaise($user));
        $this->assertSame(2, OrderPayment::query()->where('status', OrderPaymentRecordStatus::Paid)->count());

        $this->postWebhook('evt_wallet_part', 'payment.captured', $razorpayOrderId, 'pay_wallet_part', (int) $attempt->amount_paise)
            ->assertOk()
            ->assertJson(['status' => 'duplicate']);
        $this->checkoutFor($shopper)
            ->call('confirmRazorpayPayment', 'pay_wallet_part', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_wallet_part'));

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, WalletTransaction::query()->where('idempotency_key', 'wallet-order-'.$attempt->public_reference)->count());
        $this->assertSame(0, app(WalletService::class)->balancePaise($user));
    }

    public function test_wallet_covering_the_whole_order_skips_razorpay(): void
    {
        $this->setMinimumOrderValue(0);
        $shopper = $this->makeShopper('Wallet Full', '+919876500602');
        $user = $shopper['profile']->user;
        app(WalletService::class)->credit($user, 200000, WalletTransactionSource::AdminAdjustment, 'seed-full', 'Seed');

        $this->checkoutFor($shopper)
            ->set('useWallet', true)
            ->call('startPayment')
            ->assertRedirect();

        $attempt = CheckoutPaymentAttempt::query()->sole();
        $order = Order::query()->sole();
        $this->assertSame(0, $this->razorpayOrderCounter);
        $this->assertSame(0, (int) $attempt->amount_paise);
        $this->assertSame(self::GRAND_TOTAL_PAISE, (int) $attempt->wallet_paise);
        $this->assertSame(CheckoutPaymentAttemptStatus::Completed, $attempt->fresh()->status);
        $this->assertSame(self::GRAND_TOTAL_PAISE, (int) $order->wallet_paise);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(1, OrderPayment::query()->count());
        $this->assertSame(200000 - self::GRAND_TOTAL_PAISE, app(WalletService::class)->balancePaise($user));
        $this->assertSame(0, CartItem::query()->whereNull('committed_order_id')->count());
        $this->assertSame([], $this->refundCalls);
    }

    public function test_wallet_balance_drop_before_finalize_creates_no_order_debits_nothing_and_refunds_the_cash(): void
    {
        $this->setMinimumOrderValue(0);
        $shopper = $this->makeShopper('Wallet Drop', '+919876500603');
        $user = $shopper['profile']->user;
        $wallets = app(WalletService::class);
        $wallets->credit($user, 50000, WalletTransactionSource::AdminAdjustment, 'seed-drop', 'Seed');

        $component = $this->checkoutFor($shopper)->set('useWallet', true)->call('startPayment');
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;
        $this->registerRemotePayment('pay_wallet_drop', $razorpayOrderId, (int) $attempt->amount_paise);

        $wallets->debit($user, 50000, WalletTransactionSource::AdminAdjustment, 'drain-drop', 'Spent elsewhere');

        $component->call('confirmRazorpayPayment', 'pay_wallet_drop', $razorpayOrderId, $this->signature($razorpayOrderId, 'pay_wallet_drop'));

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, $wallets->balancePaise($user));
        $this->assertSame(0, WalletTransaction::query()->where('idempotency_key', 'wallet-order-'.$attempt->public_reference)->count());
        $this->assertSame([['path' => 'payments/pay_wallet_drop/refund', 'amount' => (int) $attempt->amount_paise]], $this->refundCalls);
        $this->assertSame(1, CartItem::query()->whereNull('committed_order_id')->count(), 'The basket is kept.');
    }

    public function test_webview_wallet_row_is_always_visible_and_the_wallet_is_capped_by_the_minimum_order_value(): void
    {
        $shopper = $this->makeShopper('Wallet Cap', '+919876500604');
        $user = $shopper['profile']->user;

        $empty = $this->checkoutFor($shopper)
            ->assertSeeHtml('data-testid="checkout-wallet"')
            ->assertSeeHtml('data-testid="checkout-wallet-balance"')
            ->assertSee('Cashback you earn can be used here');
        $this->assertMatchesRegularExpression('/data-testid="checkout-use-wallet"[^>]*disabled/', $empty->html());

        // Default minimum order value is ₹1,000: a ₹1,235 total lets the wallet pay at most ₹235.
        app(WalletService::class)->credit($user, 50000, WalletTransactionSource::AdminAdjustment, 'seed-cap', 'Seed');
        $capped = $this->checkoutFor($shopper)
            ->set('useWallet', true)
            ->assertSee('You can use up to ₹235 on this order (at least ₹1,000 must be paid online)')
            ->assertSeeHtml('data-testid="checkout-wallet-applied"')
            ->assertSeeHtml('data-testid="checkout-to-pay"');
        $this->assertDoesNotMatchRegularExpression('/data-testid="checkout-use-wallet"[^>]*disabled/', $capped->html());
        $this->assertSame(23500, $capped->viewData('walletSummary')['applied_paise']);
        $this->assertSame(100000, $capped->viewData('walletSummary')['payable_after_wallet_paise']);

        $capped->call('startPayment')->assertHasNoErrors();
        $attempt = CheckoutPaymentAttempt::query()->sole();
        $this->assertSame(23500, (int) $attempt->wallet_paise);
        $this->assertSame(100000, (int) $attempt->amount_paise);
        $this->assertSame(50000, app(WalletService::class)->balancePaise($user), 'The wallet is only debited at finalize.');

        // An order no larger than the minimum cannot use the wallet at all.
        $this->setMinimumOrderValue(self::GRAND_TOTAL_PAISE);
        $small = $this->checkoutFor($shopper)->set('useWallet', true)
            ->assertSee("Wallet can't be used on an order this small", false);
        $this->assertMatchesRegularExpression('/data-testid="checkout-use-wallet"[^>]*disabled/', $small->html());
        $this->assertSame(0, $small->viewData('walletSummary')['applied_paise']);

        // A minimum of zero lets the wallet cover the whole order.
        $this->setMinimumOrderValue(0);
        $wallets = app(WalletService::class);
        $wallets->credit($user, 100000, WalletTransactionSource::AdminAdjustment, 'seed-cap-more', 'Seed');
        $full = $this->checkoutFor($shopper)->set('useWallet', true);
        $this->assertSame(self::GRAND_TOTAL_PAISE, $full->viewData('walletSummary')['applied_paise']);
        $this->assertSame(0, $full->viewData('walletSummary')['payable_after_wallet_paise']);
    }

    public function test_webview_wallet_shows_pending_cashback_and_reversal_reasons_and_hides_them_when_the_switch_is_off(): void
    {
        $this->product->update(['cashback_type' => ProductCashbackType::Percent, 'cashback_value' => 1000]);
        $shopper = $this->makeShopper('Cb Pending', '+919876500731');
        $user = $shopper['profile']->user;
        $order = $this->payWebviewOrder($shopper, 'pay_cb_pending');

        $this->actingAs($user, 'webview')->get(route('whatsapp.webview.wallet'))
            ->assertOk()
            ->assertSee('data-testid="wallet-pending-cashback"', false)
            ->assertSee('Pending cashback')
            ->assertSee($order->order_code)
            ->assertSee('after delivery')
            ->assertSee('₹120');

        $this->setCashbackSettings(false, 0);
        $this->actingAs($user, 'webview')->get(route('whatsapp.webview.wallet'))
            ->assertOk()
            ->assertDontSee('data-testid="wallet-pending-cashback"', false)
            ->assertDontSee('Pending cashback');

        $this->setCashbackSettings(true, 0);
        app(WalletService::class)->credit($user, 12000, WalletTransactionSource::Cashback, 'cashback-order-'.$order->id, 'Cashback');
        app(WalletService::class)->reverse(
            $user,
            12000,
            'cashback-reversal-refund-9999',
            "Cashback reversed — order {$order->order_code} was refunded",
            $order,
        );
        $this->actingAs($user, 'webview')->get(route('whatsapp.webview.wallet'))
            ->assertOk()
            ->assertSee("Cashback reversed — order {$order->order_code} was refunded")
            ->assertSee('data-testid="wallet-row-reason"', false);

        $this->setCashbackSettings(false, 0);
        $this->actingAs($user, 'webview')->get(route('whatsapp.webview.wallet'))
            ->assertOk()
            ->assertDontSee('was refunded')
            ->assertDontSee('data-testid="wallet-row-reason"', false);
    }

    public function test_webview_orders_snapshot_cashback_and_follow_the_minimum_order_rule_and_the_switch(): void
    {
        $this->product->update(['cashback_type' => ProductCashbackType::Percent, 'cashback_value' => 1000]);

        $earning = $this->payWebviewOrder($this->makeShopper('Cb Earn', '+919876500701'), 'pay_cb_earn');
        $this->assertSame(12000, (int) $earning->items->sum('cashback_paise'));

        $this->setCashbackSettings(true, self::ITEM_PAISE);
        $atMinimum = $this->payWebviewOrder($this->makeShopper('Cb At Min', '+919876500702'), 'pay_cb_at_min');
        $this->assertSame(12000, (int) $atMinimum->items->sum('cashback_paise'), 'The items total meeting the minimum earns cashback.');

        $this->setCashbackSettings(true, self::ITEM_PAISE + 100);
        $below = $this->payWebviewOrder($this->makeShopper('Cb Below', '+919876500703'), 'pay_cb_below');
        $this->assertSame(self::GRAND_TOTAL_PAISE, (int) $below->payable_amount_paise);
        $this->assertSame(0, (int) $below->items->sum('cashback_paise'), 'The delivery fee does not count toward the minimum.');

        $this->setCashbackSettings(false, 0);
        $off = $this->payWebviewOrder($this->makeShopper('Cb Off', '+919876500704'), 'pay_cb_off');
        $this->assertSame(0, (int) $off->items->sum('cashback_paise'));
    }

    public function test_webview_confirmation_popup_and_wallet_page_are_owner_only_and_hidden_when_cashback_is_off(): void
    {
        $this->product->update(['cashback_type' => ProductCashbackType::Percent, 'cashback_value' => 1000]);
        $owner = $this->makeShopper('Cb Owner', '+919876500711');
        $intruder = $this->makeShopper('Cb Intruder', '+919876500712');
        $ownerUser = $owner['profile']->user;
        $order = $this->payWebviewOrder($owner, 'pay_cb_owner');
        $confirmation = route('whatsapp.webview.order-confirmation', ['publicReference' => $order->order_code]);
        app(WalletService::class)->credit($ownerUser, 4500, WalletTransactionSource::Cashback, 'cb-owner-credit', 'Cashback');
        app(WalletService::class)->credit($intruder['profile']->user, 700, WalletTransactionSource::AdminAdjustment, 'cb-intruder-credit', 'Top up');

        $this->actingAs($ownerUser, 'webview')->get($confirmation)
            ->assertOk()
            ->assertSee('data-testid="cashback-popup"', false)
            ->assertSee('earn ₹120 cashback!', false)
            ->assertSee('Credited to your wallet once your order is delivered')
            ->assertSee('data-testid="cashback-popup-close"', false)
            ->assertSee('aria-label="Close"', false)
            ->assertSee('Check your balance in your wallet')
            ->assertSee('data-testid="cashback-popup-wallet"', false)
            ->assertDontSee('View my wallet')
            ->assertDontSee('cashback-popup__btn', false)
            ->assertSee('href="'.route('whatsapp.webview.wallet').'"', false)
            ->assertSee('data-reference="'.$order->order_code.'"', false)
            ->assertSee('cashback-popup.js', false);
        $this->actingAs($intruder['profile']->user, 'webview')->get($confirmation)->assertNotFound();

        $this->actingAs($ownerUser, 'webview')->get(route('whatsapp.webview.wallet'))
            ->assertOk()
            ->assertSee('₹45')
            ->assertSee('data-testid="wallet-balance-amount"', false)
            ->assertSee('Cashback')
            ->assertDontSee('₹7');
        $this->actingAs($intruder['profile']->user, 'webview')->get(route('whatsapp.webview.wallet'))
            ->assertOk()
            ->assertSee('₹7')
            ->assertDontSee('₹45');
        $this->assertContains(
            EnsureWebviewSession::class,
            app('router')->getRoutes()->getByName('whatsapp.webview.wallet')->gatherMiddleware(),
            'The wallet sits behind the webview session guard like every other /w page.',
        );

        $this->setCashbackSettings(false, 0);
        $this->actingAs($ownerUser, 'webview')->get($confirmation)
            ->assertOk()
            ->assertDontSee('data-testid="cashback-popup"', false)
            ->assertDontSee('ashback');
        $this->actingAs($ownerUser, 'webview')->get(route('whatsapp.webview.wallet'))
            ->assertOk()
            ->assertSee('Wallet credit')
            ->assertDontSee('ashback');
    }

    public function test_webview_cart_and_checkout_show_the_add_more_hint_only_while_short_of_the_minimum(): void
    {
        $this->product->update(['cashback_type' => ProductCashbackType::Percent, 'cashback_value' => 1000]);
        $shopper = $this->makeShopper('Cb Hint', '+919876500721');
        $user = $shopper['profile']->user;

        $this->setCashbackSettings(true, self::ITEM_PAISE + 50000);
        foreach (['/w/cart', '/w/checkout'] as $path) {
            $this->actingAs($user, 'webview')->get($path)
                ->assertOk()
                ->assertSee('data-testid="cashback-minimum-hint"', false)
                ->assertSee('<b>₹500</b> more to earn cashback', false);
        }

        $this->setCashbackSettings(true, self::ITEM_PAISE);
        $this->actingAs($user, 'webview')->get('/w/cart')->assertOk()->assertDontSee('cashback-minimum-hint', false);

        $this->setCashbackSettings(true, self::ITEM_PAISE + 50000);
        $this->product->update(['cashback_type' => ProductCashbackType::None, 'cashback_value' => 0]);
        $this->actingAs($user, 'webview')->get('/w/cart')->assertOk()->assertDontSee('cashback-minimum-hint', false);

        $this->product->update(['cashback_type' => ProductCashbackType::Percent, 'cashback_value' => 1000]);
        $this->setCashbackSettings(false, self::ITEM_PAISE + 50000);
        $this->actingAs($user, 'webview')->get('/w/cart')->assertOk()->assertDontSee('cashback-minimum-hint', false);
    }

    /**
     * The wallet may only pay what exceeds the minimum order value, so wallet-heavy tests lower it to zero.
     */
    private function setMinimumOrderValue(int $paise): void
    {
        SystemSetting::query()->updateOrCreate(['key' => SystemSettingService::KEY_MINIMUM_ORDER_VALUE_PAISE], ['value' => (string) $paise]);
    }

    private function setCashbackSettings(bool $enabled, int $minimumPaise): void
    {
        $this->app['auth']->shouldUse('web');
        $admin = User::query()->where('email', 'cashback-admin@example.test')->first()
            ?? User::factory()->create(['email' => 'cashback-admin@example.test', 'account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        app(CashbackSettings::class)->update($admin, $enabled, $minimumPaise);
    }

    /**
     * Pays the shopper's basket through the webview Razorpay flow and returns the placed order with its items.
     *
     * @param  array{profile: CustomerProfile, address: CustomerAddress}  $shopper
     */
    private function payWebviewOrder(array $shopper, string $paymentId): Order
    {
        $component = $this->checkoutFor($shopper)->call('startPayment')->assertHasNoErrors();
        $attempt = CheckoutPaymentAttempt::query()->latest('id')->firstOrFail();
        $razorpayOrderId = (string) $attempt->razorpay_order_id;

        $this->registerRemotePayment($paymentId, $razorpayOrderId, (int) $attempt->amount_paise);
        $component->call('confirmRazorpayPayment', $paymentId, $razorpayOrderId, $this->signature($razorpayOrderId, $paymentId));

        return Order::query()->with('items')->latest('id')->firstOrFail();
    }

    /**
     * @param  array{profile: CustomerProfile, address: CustomerAddress}  $shopper
     */
    private function checkoutFor(array $shopper): Testable
    {
        return Livewire::actingAs($shopper['profile']->user, 'webview')->test(WebviewCheckout::class);
    }

    private function openedCheckoutJs(Testable $component): string
    {
        return (string) json_encode($component->effects['xjs'] ?? []);
    }

    /**
     * A webview customer with a ₹1,200 basket, a serviceable ₹35-delivery address and a WhatsApp order link.
     *
     * @return array{profile: CustomerProfile, address: CustomerAddress}
     */
    private function makeShopper(string $name, string $mobile): array
    {
        $this->app['auth']->shouldUse('web');

        $profile = app(CustomerPortalService::class)->registerFromWhatsapp($name, $mobile);
        app(WhatsappOrderLinkService::class)->issue($profile, ltrim($mobile, '+'));

        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'W3 Area'],
            ['is_active' => true],
        );
        $serviceArea = ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '5604'.str_pad((string) (10 + $this->shopperCounter++), 2, '0', STR_PAD_LEFT),
            'delivery_charge_paise' => self::DELIVERY_PAISE,
            'is_active' => true,
        ])->fresh(['area.city']);

        $address = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => $name,
            'recipient_mobile' => $mobile,
            'address_line_1' => '7 Harvest Lane',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'pincode' => $serviceArea->pincode,
            'is_default' => true,
            'is_active' => true,
        ]);

        app(CartService::class)->add($profile->user, $this->product->id, $this->package->id, 1);

        return ['profile' => $profile, 'address' => $address];
    }

    private function stockProduct(string $onHand, ?Product $product = null): void
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'W3 Hub Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'W3 Hub'],
            [
                'store_code' => 'W3HUB01',
                'contact_person' => 'Hub Lead',
                'mobile_number' => '9876500998',
                'email' => 'w3hub@naatibasket.test',
                'address' => 'Hub Rd',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ],
        );

        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => ($product ?? $this->product)->id],
            ['quantity_on_hand' => $onHand, 'reserved_quantity' => '0.000', 'is_active' => true],
        );
    }
}
