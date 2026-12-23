<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\ProductCashbackType;
use App\Enums\RefundDestination;
use App\Enums\UnitOfMeasure;
use App\Enums\WalletTransactionSource;
use App\Exceptions\InsufficientWalletBalanceException;
use App\Livewire\Admin\Customers\Show as AdminCustomerShow;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\Wallet as StorefrontWallet;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\CheckoutPaymentAttempt;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\CartService;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\OrderCashbackService;
use App\Services\OrderDeliveryService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderRefundService;
use App\Services\ProductService;
use App\Services\SystemSettingService;
use App\Services\WalletService;
use App\Support\PermissionRegistry;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class WalletCashbackCheckoutRefundTest extends TestCase
{
    use RefreshDatabase;

    private const PRICE_PAISE = 100000;

    private User $admin;

    private User $accountsStaff;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));

        $this->admin = $this->makeStaff(AdminRole::Admin);
        $this->accountsStaff = $this->makeStaff(AdminRole::AccountsStaff);
        $this->superAdmin = $this->makeStaff(AdminRole::SuperAdmin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_cashback_snapshot_follows_the_product_rule_and_is_credited_once_on_delivery(): void
    {
        Storage::fake('local');
        [$user, $profile] = $this->makeCustomer('WCB-1');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$percent, $percentPackage] = $this->makeProduct('Cashback Tomato', 'cb-tomato', ProductCashbackType::Percent, 1000);
        [$fixed, $fixedPackage] = $this->makeProduct('Cashback Onion', 'cb-onion', ProductCashbackType::Fixed, 2500);
        [$plain, $plainPackage] = $this->makeProduct('Plain Carrot', 'plain-carrot', ProductCashbackType::None, 0);
        foreach ([$percent, $fixed, $plain] as $product) {
            $this->stockProduct($product);
        }
        app(CartService::class)->add($user, $percent->id, $percentPackage->id, 1);
        app(CartService::class)->add($user, $fixed->id, $fixedPackage->id, 2);
        app(CartService::class)->add($user, $plain->id, $plainPackage->id, 1);

        $order = $this->checkout($user, $address, 'cb-1');

        $byProduct = $order->items()->get()->keyBy('product_id');
        $this->assertSame(intdiv((int) $byProduct[$percent->id]->net_line_paise * 1000, 10000), (int) $byProduct[$percent->id]->cashback_paise);
        $this->assertSame(10000, (int) $byProduct[$percent->id]->cashback_paise);
        $this->assertSame(5000, (int) $byProduct[$fixed->id]->cashback_paise);
        $this->assertSame(0, (int) $byProduct[$plain->id]->cashback_paise);

        $wallets = app(WalletService::class);
        $this->assertSame(0, $wallets->balancePaise($user), 'Nothing is credited before delivery.');

        $this->deliver($order);
        $this->assertSame(15000, $wallets->balancePaise($user));

        app(OrderCashbackService::class)->creditForDeliveredOrder($order->fresh());
        $this->assertSame(15000, $wallets->balancePaise($user));
        $this->assertSame(1, WalletTransaction::query()->where('idempotency_key', 'cashback-order-'.$order->id)->count());
        $this->assertSame(15000, app(OrderCashbackService::class)->summaryFor($order->fresh())['credited_paise']);
    }

    public function test_cancelled_orders_earn_no_cashback_and_product_edits_never_change_a_placed_snapshot(): void
    {
        [$user, $profile] = $this->makeCustomer('WCB-2');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Cashback Beans', 'cb-beans', ProductCashbackType::Percent, 1000);
        $this->stockProduct($product);
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $order = $this->checkout($user, $address, 'cb-2');

        $product->update(['cashback_type' => ProductCashbackType::Percent, 'cashback_value' => 5000]);
        $this->assertSame(10000, (int) $order->items()->firstOrFail()->cashback_paise);

        app(OrderFulfillmentService::class)->cancelOrder($this->superAdmin, $order->fresh(), 'Customer asked');
        app(OrderCashbackService::class)->creditForDeliveredOrder($order->fresh());

        $this->assertSame(0, app(WalletService::class)->balancePaise($user));
        $this->assertSame(0, WalletTransaction::query()->where('source', WalletTransactionSource::Cashback->value)->count());
    }

    public function test_refund_takes_cashback_back_proportionally_and_never_below_zero(): void
    {
        Storage::fake('local');
        [$user, $order] = $this->deliveredCashbackOrder('WCB-3');
        $wallets = app(WalletService::class);
        $this->assertSame(10000, $wallets->balancePaise($user));

        $wallets->debit($user, 8000, WalletTransactionSource::AdminAdjustment, 'spent-wcb-3', 'Spent');

        $half = $this->refundAndApprove($order, 50000, 'wcb-3-half');
        $this->assertSame(OrderRefundStatus::Processed, $half->status);
        $this->assertSame(5000, (int) $order->items()->firstOrFail()->fresh()->cashback_reversed_paise);
        $this->assertSame(0, $wallets->balancePaise($user), 'Only the 2,000 left could be taken back.');
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'wallet.reversal_shortfall')->count());

        $rest = $this->refundAndApprove($order->fresh(), 50000, 'wcb-3-rest');
        $this->assertSame(OrderRefundStatus::Processed, $rest->status);
        $this->assertSame(10000, (int) $order->items()->firstOrFail()->fresh()->cashback_reversed_paise);
        $this->assertSame(0, $wallets->balancePaise($user));
        $this->assertSame(0, (int) $wallets->walletFor($user)->fresh()->balance_paise);
        $this->assertSame(2, AdminAuditLog::query()->where('action', 'wallet.reversal_shortfall')->count());
    }

    public function test_partial_wallet_checkout_debits_once_at_finalize_and_splits_the_tender(): void
    {
        $this->setMinimumOrderValue(0);
        [$user, $profile] = $this->makeCustomer('WCB-4');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Wallet Tomato', 'w-tomato');
        $this->stockProduct($product);
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $wallets = app(WalletService::class);
        $wallets->credit($user, 30000, WalletTransactionSource::AdminAdjustment, 'seed-4', 'Seed');

        $started = app(CheckoutPaymentAttemptService::class)->initiate($user, $this->checkoutData($address, 'wallet-4', true));
        $attempt = $started['attempt'];
        $this->assertSame(70000, (int) $attempt->amount_paise);
        $this->assertSame(30000, (int) $attempt->wallet_paise);
        $this->assertSame(30000, $wallets->balancePaise($user));

        $order = app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($user, $this->checkoutData($address, 'wallet-4', true));

        $this->assertSame(self::PRICE_PAISE, (int) $order->payable_amount_paise);
        $this->assertSame(30000, (int) $order->wallet_paise);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(0, $wallets->balancePaise($user));
        $this->assertEqualsCanonicalizing([30000, 70000], $order->payments()->pluck('captured_amount_paise')->map(fn ($value): int => (int) $value)->all());
        $this->assertSame(1, WalletTransaction::query()->where('idempotency_key', 'wallet-order-'.$attempt->public_reference)->count());
    }

    public function test_full_wallet_checkout_skips_the_gateway_and_replays_never_debit_twice(): void
    {
        $this->setMinimumOrderValue(0);
        [$user, $profile] = $this->makeCustomer('WCB-5');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Wallet Onion', 'w-onion');
        $this->stockProduct($product);
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $wallets = app(WalletService::class);
        $wallets->credit($user, 150000, WalletTransactionSource::AdminAdjustment, 'seed-5', 'Seed');

        $order = app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($user, $this->checkoutData($address, 'wallet-5', true));

        $attempt = CheckoutPaymentAttempt::query()->sole();
        $this->assertSame(0, (int) $attempt->amount_paise);
        $this->assertNull($attempt->razorpay_order_id);
        $this->assertSame(self::PRICE_PAISE, (int) $order->wallet_paise);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(1, $order->payments()->count());
        $this->assertSame('wallet', $order->payments()->firstOrFail()->gateway);
        $this->assertSame(50000, $wallets->balancePaise($user));
        $this->assertSame(0, CartItem::query()->whereNull('committed_order_id')->count());

        $replay = app(CheckoutPaymentAttemptService::class)->completeWalletOnly($user, $attempt->fresh());
        $this->assertSame(1, Order::query()->count());
        $this->assertSame($order->id, $replay['order']?->id);
        $this->assertSame(50000, $wallets->balancePaise($user));
        $this->assertSame(1, WalletTransaction::query()->where('source', WalletTransactionSource::OrderPayment->value)->count());
    }

    public function test_balance_drop_before_finalize_rolls_the_order_back_and_a_changed_balance_is_rechecked_on_replay(): void
    {
        $this->setMinimumOrderValue(0);
        [$user, $profile] = $this->makeCustomer('WCB-6');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Wallet Beans', 'w-beans');
        $this->stockProduct($product);
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $wallets = app(WalletService::class);
        $wallets->credit($user, 30000, WalletTransactionSource::AdminAdjustment, 'seed-6', 'Seed');

        $service = app(CheckoutPaymentAttemptService::class);
        $attempt = $service->initiate($user, $this->checkoutData($address, 'wallet-6', true))['attempt'];
        $wallets->debit($user, 30000, WalletTransactionSource::AdminAdjustment, 'drain-6', 'Spent elsewhere');

        try {
            $service->initiate($user, $this->checkoutData($address, 'wallet-6', true));
            $this->fail('A changed wallet balance must be rejected before Pay.');
        } catch (InsufficientWalletBalanceException $exception) {
            $this->assertSame('Wallet balance changed, please retry.', $exception->getMessage());
        }

        $outcome = $service->acceptVerifiedCapture($user, $attempt, 'sandbox_pay_drop', 70000, 'INR', ['id' => 'sandbox_pay_drop', 'status' => 'captured'], 'signature');

        $this->assertNull($outcome['order']);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, WalletTransaction::query()->where('idempotency_key', 'wallet-order-'.$attempt->public_reference)->count());
        $this->assertSame(0, $wallets->balancePaise($user));
        $this->assertSame(1, CartItem::query()->whereNull('committed_order_id')->count());
    }

    public function test_storefront_livewire_checkout_with_wallet_covering_everything_places_the_order(): void
    {
        $this->setMinimumOrderValue(0);
        [$user, $profile] = $this->makeCustomer('WCB-7');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Wallet Spinach', 'w-spinach');
        $this->stockProduct($product);
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        app(WalletService::class)->credit($user, 120000, WalletTransactionSource::AdminAdjustment, 'seed-7', 'Seed');

        $this->actingAs($user);
        Livewire::test(Checkout::class)
            ->set('customerAddressId', $address->id)
            ->set('scheduledDeliveryDate', '2026-12-16')
            ->set('deliverySlot', DeliverySlot::Morning->value)
            ->set('paymentMethod', OrderPaymentMethod::Upi->value)
            ->set('useWallet', true)
            ->assertSee('Place Order with Wallet')
            ->call('placeOrder')
            ->assertRedirect(route('storefront.order-confirmation'));

        $order = Order::query()->sole();
        $this->assertSame(self::PRICE_PAISE, (int) $order->wallet_paise);
        $this->assertSame(20000, app(WalletService::class)->balancePaise($user));
    }

    public function test_refund_destination_wallet_settles_instantly_and_credits_once(): void
    {
        [$user, $order] = $this->paidCashOrder('WCB-8');
        $wallets = app(WalletService::class);

        $refund = app(OrderRefundService::class)->requestRefund($this->admin, $order, 40000, 'Goodwill', 'manual', 'wallet-refund-8', destination: 'wallet');
        $this->assertSame(RefundDestination::Wallet, $refund->destination);
        $this->assertSame(OrderRefundStatus::Pending, $refund->status);
        $this->assertSame(0, $wallets->balancePaise($user));

        $processed = app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $refund);
        $this->assertSame(OrderRefundStatus::Processed, $processed->status);
        $this->assertSame(40000, $wallets->balancePaise($user));
        $this->assertSame(OrderPaymentStatus::PartiallyRefunded, $order->fresh()->payment_status);

        app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $refund->fresh());
        $again = app(OrderRefundService::class)->requestRefund($this->admin, $order->fresh(), 40000, 'Goodwill', 'manual', 'wallet-refund-8', destination: 'wallet');

        $this->assertSame($refund->id, $again->id);
        $this->assertSame(40000, $wallets->balancePaise($user));
        $this->assertSame(1, WalletTransaction::query()->where('idempotency_key', 'refund-'.$refund->id)->count());
    }

    public function test_refund_of_a_mixed_order_returns_the_wallet_part_to_the_wallet_and_the_rest_to_the_original_method(): void
    {
        [$user, $order] = $this->mixedOrder('WCB-9', 30000);
        $wallets = app(WalletService::class);
        $this->assertSame(0, $wallets->balancePaise($user));

        $first = app(OrderRefundService::class)->requestRefund($this->admin, $order, 100000, 'Customer cancelled', 'manual', 'mixed-refund-9');
        $rows = OrderRefund::query()->where('order_id', $order->id)->orderBy('id')->get();

        $this->assertCount(2, $rows);
        $this->assertSame($first->id, $rows[0]->id);
        $wallet = $rows->firstWhere('destination', RefundDestination::Wallet);
        $original = $rows->firstWhere('destination', RefundDestination::OriginalMethod);
        $this->assertSame(30000, (int) $wallet->amount_paise);
        $this->assertSame(70000, (int) $original->amount_paise);

        foreach ($rows as $row) {
            app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $row);
        }
        foreach ($rows as $row) {
            app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $row->fresh());
        }

        $this->assertSame(30000, $wallets->balancePaise($user));
        $this->assertSame(0, OrderRefund::query()->where('order_id', $order->id)->where('status', '!=', OrderRefundStatus::Processed->value)->count());
        $this->assertSame(OrderPaymentStatus::Refunded, $order->fresh()->payment_status);

        app(OrderRefundService::class)->requestRefund($this->admin, $order->fresh(), 100000, 'Customer cancelled', 'manual', 'mixed-refund-9');
        $this->assertSame(2, OrderRefund::query()->where('order_id', $order->id)->count());
    }

    public function test_cancelling_a_mixed_order_requests_the_wallet_part_back_to_the_wallet(): void
    {
        [$user, $order] = $this->mixedOrder('WCB-10', 30000);

        app(OrderFulfillmentService::class)->cancelOrder($this->superAdmin, $order, 'Changed my mind');

        $refunds = OrderRefund::query()->where('order_id', $order->id)->get();
        $this->assertSame(100000, (int) $refunds->sum('amount_paise'));
        $this->assertSame(30000, (int) $refunds->firstWhere('destination', RefundDestination::Wallet)->amount_paise);

        foreach ($refunds as $refund) {
            app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $refund);
        }
        $this->assertSame(30000, app(WalletService::class)->balancePaise($user));
    }

    public function test_storefront_wallet_page_shows_balance_order_links_and_paginates(): void
    {
        [$user, $order] = $this->paidCashOrder('WCB-11');
        $wallets = app(WalletService::class);
        foreach (range(1, 16) as $index) {
            $wallets->credit($user, 100, WalletTransactionSource::AdminAdjustment, 'page-'.$index, 'Top up '.$index);
        }
        $wallets->credit($user, 500, WalletTransactionSource::Cashback, 'cashback-page-order', 'Cashback', $order);

        $this->actingAs($user);
        $component = Livewire::test(StorefrontWallet::class)
            ->assertSee($order->order_code)
            ->assertSeeHtml('data-testid="wallet-balance-amount"')
            ->assertSeeHtml('data-testid="wallet-pagination"');

        $this->assertSame(15, substr_count($component->html(), 'data-testid="wallet-row"'));

        [$other] = $this->makeCustomer('WCB-11B');
        $this->actingAs($other);
        Livewire::test(StorefrontWallet::class)->assertSeeHtml('data-testid="wallet-empty"');
    }

    public function test_admin_wallet_adjustment_needs_permission_reason_and_is_audited(): void
    {
        [$user, $profile] = $this->makeCustomer('WCB-12');
        $wallets = app(WalletService::class);

        $support = $this->makeStaff(AdminRole::SupportStaff);
        Livewire::actingAs($support)
            ->test(AdminCustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'wallet')
            ->assertSet('tab', 'wallet')
            ->set('wallet_adjust_amount_rupees', '50')
            ->set('wallet_adjust_reason', 'Trying anyway')
            ->call('adjustWallet')
            ->assertForbidden();
        $this->assertSame(0, $wallets->balancePaise($user));

        $component = Livewire::actingAs($this->admin)
            ->test(AdminCustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'wallet')
            ->set('wallet_adjust_type', 'credit')
            ->set('wallet_adjust_amount_rupees', '50')
            ->set('wallet_adjust_reason', '')
            ->call('adjustWallet')
            ->assertHasErrors(['wallet_adjust_reason']);
        $this->assertSame(0, $wallets->balancePaise($user));

        $component->set('wallet_adjust_reason', 'Late delivery goodwill')->call('adjustWallet')->assertHasNoErrors();
        $this->assertSame(5000, $wallets->balancePaise($user));
        $transaction = WalletTransaction::query()->where('source', WalletTransactionSource::AdminAdjustment->value)->sole();
        $this->assertSame('Late delivery goodwill', $transaction->note);
        $this->assertSame($this->admin->id, (int) $transaction->created_by);
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'wallet.credit')->count());

        $component->set('wallet_adjust_type', 'debit')
            ->set('wallet_adjust_amount_rupees', '80')
            ->set('wallet_adjust_reason', 'Too much')
            ->call('adjustWallet')
            ->assertHasErrors(['wallet_adjust_amount_rupees']);
        $this->assertSame(5000, $wallets->balancePaise($user));

        $component->set('wallet_adjust_amount_rupees', '20')->call('adjustWallet')->assertHasNoErrors();
        $this->assertSame(3000, $wallets->balancePaise($user));
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'wallet.debit')->count());
    }

    public function test_wallet_permissions_are_seeded_for_the_expected_roles(): void
    {
        $this->assertContains('wallet.view', PermissionRegistry::allNames());
        $this->assertContains('wallet.adjust', PermissionRegistry::allNames());

        foreach ([AdminRole::Admin, AdminRole::AccountsStaff] as $role) {
            $user = $this->makeStaff($role);
            $this->assertTrue($user->can('wallet.view'), $role->value);
            $this->assertTrue($user->can('wallet.adjust'), $role->value);
        }

        $support = $this->makeStaff(AdminRole::SupportStaff);
        $this->assertTrue($support->can('wallet.view'));
        $this->assertFalse($support->can('wallet.adjust'));

        $this->assertFalse($this->makeStaff(AdminRole::DeliveryPartner)->can('wallet.view'));
    }

    public function test_product_service_validates_cashback_rules(): void
    {
        $category = Category::query()->create(['name' => 'Cashback Cat', 'slug' => 'cashback-cat', 'is_active' => true]);
        $base = [
            'category_id' => $category->id,
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'selling_price_paise' => 5000,
            'actual_price_paise' => 6000,
        ];

        $product = app(ProductService::class)->create($this->admin, $base + ['name' => 'CB One', 'sku' => 'CB-ONE', 'cashback_type' => 'percent', 'cashback_value' => 750]);
        $this->assertSame(ProductCashbackType::Percent, $product->cashback_type);
        $this->assertSame(750, (int) $product->cashback_value);

        foreach ([
            ['percent', 10001, 'cashback_percent'],
            ['fixed', 5001, 'cashback_fixed_rupees'],
        ] as [$type, $value, $errorKey]) {
            try {
                app(ProductService::class)->create($this->admin, $base + ['name' => 'CB Bad '.$type, 'sku' => 'CB-BAD-'.$type, 'cashback_type' => $type, 'cashback_value' => $value]);
                $this->fail("Expected [{$errorKey}] to be rejected.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($errorKey, $exception->errors());
            }
        }

        $updated = app(ProductService::class)->update($this->admin, $product->fresh(), $base + ['name' => 'CB One', 'sku' => 'CB-ONE']);
        $this->assertSame(ProductCashbackType::Percent, $updated->cashback_type);
        $this->assertSame(750, (int) $updated->cashback_value);

        $plain = app(ProductService::class)->create($this->admin, $base + ['name' => 'CB Plain', 'sku' => 'CB-PLAIN']);
        $this->assertSame(ProductCashbackType::None, $plain->cashback_type);
    }

    /**
     * @return array{0: User, 1: Order}
     */
    private function paidCashOrder(string $code): array
    {
        [$user, $profile] = $this->makeCustomer($code);
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Order '.$code, 'order-'.strtolower($code));
        $this->stockProduct($product);
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        return [$user, $this->checkout($user, $address, 'key-'.$code)];
    }

    /**
     * @return array{0: User, 1: Order}
     */
    private function mixedOrder(string $code, int $walletPaise): array
    {
        $this->setMinimumOrderValue(0);
        [$user, $profile] = $this->makeCustomer($code);
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Mixed '.$code, 'mixed-'.strtolower($code));
        $this->stockProduct($product);
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        app(WalletService::class)->credit($user, $walletPaise, WalletTransactionSource::AdminAdjustment, 'seed-'.$code, 'Seed');

        $order = app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($user, $this->checkoutData($address, 'key-'.$code, true));
        $this->assertSame($walletPaise, (int) $order->wallet_paise);

        return [$user, $order->fresh()];
    }

    /**
     * @return array{0: User, 1: Order}
     */
    private function deliveredCashbackOrder(string $code): array
    {
        [$user, $profile] = $this->makeCustomer($code);
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Cashback '.$code, 'cashback-'.strtolower($code), ProductCashbackType::Percent, 1000);
        $this->stockProduct($product);
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $order = $this->checkout($user, $address, 'key-'.$code);
        $this->deliver($order);

        return [$user, $order->fresh()];
    }

    private function refundAndApprove(Order $order, int $amountPaise, string $key): OrderRefund
    {
        $refund = app(OrderRefundService::class)->requestRefund($this->admin, $order, $amountPaise, 'Refund', 'manual', $key);

        return app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $refund);
    }

    private function deliver(Order $order): void
    {
        $order->update(['delivery_status' => OrderDeliveryStatus::OutForDelivery]);
        app(OrderDeliveryService::class)->markDelivered($this->superAdmin, $order->fresh(), 'Handed over');
    }

    private function checkout(User $user, CustomerAddress $address, string $key): Order
    {
        return app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($user, $this->checkoutData($address, $key, false));
    }

    /**
     * @return array<string, mixed>
     */
    private function checkoutData(CustomerAddress $address, string $key, bool $useWallet): array
    {
        return [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'payment_method' => OrderPaymentMethod::Upi->value,
            'idempotency_key' => $key,
            'use_wallet' => $useWallet,
        ];
    }

    /**
     * The wallet may only pay what exceeds the minimum order value, so wallet-heavy tests lower it to zero.
     */
    private function setMinimumOrderValue(int $paise): void
    {
        SystemSetting::query()->updateOrCreate(['key' => SystemSettingService::KEY_MINIMUM_ORDER_VALUE_PAISE], ['value' => (string) $paise]);
    }

    private function makeStaff(AdminRole $role): User
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole($role->value);

        return $user;
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::query()->create(['user_id' => $user->id, 'customer_code' => $code]);
        $user->setRelation('customerProfile', $profile);

        return [$user, $profile];
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, string $slug, ProductCashbackType $type = ProductCashbackType::None, int $value = 0): array
    {
        $category = Category::query()->firstOrCreate(['slug' => 'wallet-greens'], ['name' => 'Greens', 'is_active' => true]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'WC-'.strtoupper(substr(md5($slug), 0, 8)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => self::PRICE_PAISE + 1000,
            'selling_price_paise' => self::PRICE_PAISE,
            'is_active' => true,
            'short_description' => $name,
            'cashback_type' => $type,
            'cashback_value' => $value,
        ]);

        $package = ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => self::PRICE_PAISE,
            'actual_price_paise' => self::PRICE_PAISE + 1000,
            'is_default' => true,
            'display_order' => 1,
        ]);

        return [$product, $package];
    }

    private function stockProduct(Product $product): void
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Wallet Hub Area'], ['is_active' => true]);
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Wallet Hub'],
            [
                'store_code' => 'WLT01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500777',
                'email' => 'wallet@naatibasket.test',
                'address' => 'Test Rd',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ],
        );

        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => $product->id],
            ['quantity_on_hand' => '50.000', 'reserved_quantity' => '0.000', 'is_active' => true],
        );
    }

    private function makeServiceArea(): ServiceArea
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $city->forceFill(['is_active' => true])->save();
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Wallet Checkout Area'], ['is_active' => true]);
        $area->forceFill(['is_active' => true])->save();

        return ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '5605'.str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT),
            'delivery_charge_paise' => 0,
            'is_active' => true,
        ])->fresh(['area.city']);
    }

    private function makeAddress(CustomerProfile $profile, ServiceArea $serviceArea): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Wallet Customer',
            'recipient_mobile' => '+919876540088',
            'address_line_1' => '88 Wallet Lane',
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
