<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CouponApplicationMode;
use App\Enums\CouponEligibilityScope;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\ProductCashbackType;
use App\Enums\UnitOfMeasure;
use App\Enums\WalletTransactionSource;
use App\Exceptions\InsufficientWalletBalanceException;
use App\Livewire\Admin\Customers\Show as AdminCustomerShow;
use App\Livewire\Admin\Orders\Show as AdminOrderShow;
use App\Livewire\Storefront\Checkout as StorefrontCheckout;
use App\Livewire\Storefront\Orders as StorefrontOrders;
use App\Livewire\Storefront\Wallet as StorefrontWallet;
use App\Models\Area;
use App\Models\Category;
use App\Models\CheckoutPaymentAttempt;
use App\Models\City;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\CartService;
use App\Services\CashbackSettings;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\OrderCashbackService;
use App\Services\OrderDeliveryService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderRefundService;
use App\Services\SystemSettingService;
use App\Services\WalletCheckoutPolicy;
use App\Services\WalletService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Stage C3: the wallet use cap (payable total minus the minimum order value), the always-visible wallet row,
 * pending cashback, and readable reasons for taken-back cashback. The webview side is covered in
 * WhatsappWebviewStageW3Test.
 */
class WalletCheckoutCapAndCashbackReasonsTest extends TestCase
{
    use RefreshDatabase;

    private const CASHBACK_PRODUCT_PAISE = 100000;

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

    public function test_the_cap_is_the_payable_total_minus_the_minimum_order_value(): void
    {
        $policy = app(WalletCheckoutPolicy::class);

        $this->setMinimumOrderValue(30000);
        $this->assertSame(5000, $policy->maxUsablePaise(35000));
        $this->assertSame(0, $policy->maxUsablePaise(30000), 'A total at the minimum leaves nothing for the wallet.');
        $this->assertSame(0, $policy->maxUsablePaise(20000));
        $this->assertSame(0, $policy->maxUsablePaise(0));

        $this->setMinimumOrderValue(0);
        $this->assertSame(35000, $policy->maxUsablePaise(35000), 'A minimum of zero lets the wallet pay the whole total.');
    }

    public function test_capped_wallet_checkout_uses_fifty_rupees_and_charges_the_gateway_three_hundred(): void
    {
        $this->setMinimumOrderValue(30000);
        [$user, $address] = $this->customerWithCart('C3-1', 35000);
        $wallets = app(WalletService::class);
        $wallets->credit($user, 50000, WalletTransactionSource::AdminAdjustment, 'seed-c3-1', 'Seed');

        $component = Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $address->id)
            ->set('useWallet', true)
            ->assertSeeHtml('data-testid="checkout-wallet"')
            ->assertSee('You can use up to ₹50 on this order (at least ₹300 must be paid online)')
            ->assertSeeHtml('data-testid="checkout-wallet-applied">−₹50<')
            ->assertSeeHtml('data-testid="checkout-to-pay">₹300<');

        $this->assertSame(WalletCheckoutPolicy::STATE_CAPPED, $component->viewData('walletSummary')['state']);
        $this->assertDoesNotMatchRegularExpression('/data-testid="checkout-use-wallet"[^>]*disabled/', $component->html());

        $started = app(CheckoutPaymentAttemptService::class)->initiate($user, $this->checkoutData($address, 'c3-1', true));
        $this->assertSame(5000, (int) $started['attempt']->wallet_paise);
        $this->assertSame(30000, (int) $started['attempt']->amount_paise);

        $order = app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($user, $this->checkoutData($address, 'c3-1', true));
        $this->assertSame(5000, (int) $order->wallet_paise);
        $this->assertSame(45000, $wallets->balancePaise($user));
    }

    public function test_an_order_at_or_below_the_minimum_cannot_use_the_wallet_and_the_toggle_is_disabled(): void
    {
        $this->setMinimumOrderValue(30000);
        [$user, $address] = $this->customerWithCart('C3-2', 30000);
        app(WalletService::class)->credit($user, 50000, WalletTransactionSource::AdminAdjustment, 'seed-c3-2', 'Seed');

        $component = Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $address->id)
            ->set('useWallet', true)
            ->assertSee("Wallet can't be used on an order this small", false)
            ->assertSeeHtml('data-testid="checkout-wallet-balance"')
            ->assertDontSeeHtml('data-testid="checkout-wallet-applied"');

        $this->assertMatchesRegularExpression('/data-testid="checkout-use-wallet"[^>]*disabled/', $component->html());
        $this->assertSame(0, $component->viewData('walletSummary')['applied_paise']);
        $component->assertSet('useWallet', false);

        $started = app(CheckoutPaymentAttemptService::class)->initiate($user, $this->checkoutData($address, 'c3-2', true));
        $this->assertSame(0, (int) $started['attempt']->wallet_paise);
        $this->assertSame(30000, (int) $started['attempt']->amount_paise);
    }

    public function test_a_minimum_of_zero_allows_the_whole_order_to_be_paid_from_the_wallet(): void
    {
        $this->setMinimumOrderValue(0);
        [$user, $address] = $this->customerWithCart('C3-3', 35000);
        app(WalletService::class)->credit($user, 50000, WalletTransactionSource::AdminAdjustment, 'seed-c3-3', 'Seed');

        Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $address->id)
            ->set('useWallet', true)
            ->assertDontSee('You can use up to')
            ->assertSeeHtml('data-testid="checkout-wallet-applied">−₹350<');

        $order = app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($user, $this->checkoutData($address, 'c3-3', true));
        $this->assertSame(35000, (int) $order->wallet_paise);
        $this->assertSame(15000, app(WalletService::class)->balancePaise($user));
    }

    public function test_the_wallet_row_shows_at_zero_balance_with_a_disabled_toggle_and_at_a_positive_balance_with_an_enabled_one(): void
    {
        $this->setMinimumOrderValue(0);
        [$user, $address] = $this->customerWithCart('C3-4', 35000);

        $empty = Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $address->id)
            ->assertSeeHtml('data-testid="checkout-wallet"')
            ->assertSeeHtml('data-testid="checkout-wallet-balance"')
            ->assertSee('Cashback you earn can be used here');
        $this->assertMatchesRegularExpression('/data-testid="checkout-use-wallet"[^>]*disabled/', $empty->html());

        app(WalletService::class)->credit($user, 10000, WalletTransactionSource::AdminAdjustment, 'seed-c3-4', 'Seed');
        $funded = Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $address->id)
            ->assertSeeHtml('data-testid="checkout-use-wallet"')
            ->assertDontSee('Cashback you earn can be used here');
        $this->assertDoesNotMatchRegularExpression('/data-testid="checkout-use-wallet"[^>]*disabled/', $funded->html());
    }

    public function test_the_wallet_row_shows_even_when_the_cashback_switch_is_off(): void
    {
        $this->setMinimumOrderValue(0);
        app(CashbackSettings::class)->update($this->admin, false, 0);
        [$user, $address] = $this->customerWithCart('C3-5', 35000);

        Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $address->id)
            ->assertSeeHtml('data-testid="checkout-wallet-balance"')
            ->assertSeeHtml('data-testid="checkout-use-wallet"');
    }

    public function test_a_coupon_lowers_the_payable_total_and_therefore_the_cap(): void
    {
        $this->setMinimumOrderValue(30000);
        [$user, $address] = $this->customerWithCart('C3-6', 35000);
        app(WalletService::class)->credit($user, 50000, WalletTransactionSource::AdminAdjustment, 'seed-c3-6', 'Seed');
        Coupon::factory()->fixed(2000)->create([
            'code' => 'CAP20',
            'application_mode' => CouponApplicationMode::Manual,
            'eligibility_scope' => CouponEligibilityScope::AllProducts,
        ]);

        $component = Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $address->id)
            ->set('useWallet', true);
        $this->assertSame(5000, $component->viewData('walletSummary')['applied_paise']);

        $component->set('couponCodeInput', 'CAP20')->call('applyCoupon')->assertHasNoErrors();
        $summary = $component->viewData('walletSummary');
        $this->assertSame(3000, $summary['cap_paise']);
        $this->assertSame(3000, $summary['applied_paise']);
        $this->assertSame(30000, $summary['payable_after_wallet_paise']);
        $component->assertSee('You can use up to ₹30 on this order (at least ₹300 must be paid online)');
    }

    public function test_the_server_ignores_a_tampered_wallet_amount_and_rechecks_the_cap_at_finalize(): void
    {
        $this->setMinimumOrderValue(30000);
        [$user, $address] = $this->customerWithCart('C3-7', 35000);
        $wallets = app(WalletService::class);
        $wallets->credit($user, 50000, WalletTransactionSource::AdminAdjustment, 'seed-c3-7', 'Seed');
        $service = app(CheckoutPaymentAttemptService::class);

        $tampered = $this->checkoutData($address, 'c3-7', true) + ['wallet_paise' => 50000, 'amount_paise' => 1];
        $attempt = $service->initiate($user, $tampered)['attempt'];
        $this->assertSame(5000, (int) $attempt->wallet_paise, 'The browser cannot choose the wallet amount.');
        $this->assertSame(30000, (int) $attempt->amount_paise);

        // The minimum is raised after the customer started paying: the wallet share no longer fits the cap.
        $this->setMinimumOrderValue(34000);
        try {
            $service->initiate($user, $tampered);
            $this->fail('A changed cap must be rejected before Pay.');
        } catch (InsufficientWalletBalanceException $exception) {
            $this->assertSame('Wallet balance changed, please retry.', $exception->getMessage());
        }

        $outcome = $service->acceptVerifiedCapture($user, $attempt, 'sandbox_pay_cap', 30000, 'INR', ['id' => 'sandbox_pay_cap', 'status' => 'captured'], 'signature');
        $this->assertNull($outcome['order']);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(50000, $wallets->balancePaise($user), 'Nothing is debited when the cap check fails.');
        $this->assertSame(0, WalletTransaction::query()->where('idempotency_key', 'wallet-order-'.$attempt->public_reference)->count());
        $this->assertSame(1, CheckoutPaymentAttempt::query()->count());
    }

    public function test_pending_cashback_sums_paid_undelivered_orders_and_leaves_out_delivered_and_cancelled_ones(): void
    {
        [$user, $profile] = $this->makeCustomer('C3-8');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Pending Tomato', 'c3-pending-tomato', self::CASHBACK_PRODUCT_PAISE, ProductCashbackType::Percent, 1000);
        $this->stockProduct($product);
        $cart = app(CartService::class);

        $cart->add($user, $product->id, $package->id, 1);
        $pendingOne = $this->checkout($user, $address, 'c3-8-a');
        $cart->add($user, $product->id, $package->id, 1);
        $pendingTwo = $this->checkout($user, $address, 'c3-8-b');
        $cart->add($user, $product->id, $package->id, 1);
        $delivered = $this->checkout($user, $address, 'c3-8-c');
        $this->deliver($delivered);
        $cart->add($user, $product->id, $package->id, 1);
        $cancelled = $this->checkout($user, $address, 'c3-8-d');
        app(OrderFulfillmentService::class)->cancelOrder($this->superAdmin, $cancelled->fresh(), 'Customer asked');

        $pending = app(OrderCashbackService::class)->pendingCashbackFor($user);
        $this->assertSame(20000, $pending['total_paise']);
        $this->assertEqualsCanonicalizing(
            [$pendingOne->order_code, $pendingTwo->order_code],
            array_column($pending['orders'], 'order_code'),
        );
        $this->assertSame([$cancelled->order_code], array_column($pending['cancelled'], 'order_code'));

        $this->actingAs($user);
        Livewire::test(StorefrontWallet::class)
            ->assertSeeHtml('data-testid="wallet-pending-cashback"')
            ->assertSee('Pending cashback')
            ->assertSee($pendingOne->order_code)
            ->assertSee($pendingTwo->order_code)
            ->assertSee('after delivery')
            ->assertSee('Cashback cancelled — order was cancelled')
            ->assertSeeHtml('data-testid="wallet-pending-total"');

        $this->assertSame(0, WalletTransaction::query()->where('order_id', $cancelled->id)->count(), 'Cancelling before delivery writes no ledger row.');

        app(CashbackSettings::class)->update($this->admin, false, 0);
        $this->assertNull(app(OrderCashbackService::class)->pendingCashbackFor($user));
        Livewire::test(StorefrontWallet::class)
            ->assertDontSeeHtml('data-testid="wallet-pending-cashback"')
            ->assertDontSee('Pending cashback');
    }

    public function test_pending_cashback_card_is_hidden_when_nothing_is_pending(): void
    {
        [$user] = $this->makeCustomer('C3-9');

        $this->assertNull(app(OrderCashbackService::class)->pendingCashbackFor($user));
        $this->actingAs($user);
        Livewire::test(StorefrontWallet::class)->assertDontSeeHtml('data-testid="wallet-pending-cashback"');
    }

    public function test_cancelling_before_delivery_shows_cashback_cancelled_on_the_order_details(): void
    {
        [$user, $profile] = $this->makeCustomer('C3-10');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Cancel Tomato', 'c3-cancel-tomato', self::CASHBACK_PRODUCT_PAISE, ProductCashbackType::Percent, 1000);
        $this->stockProduct($product);
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $order = $this->checkout($user, $address, 'c3-10');

        app(OrderFulfillmentService::class)->cancelOrder($this->superAdmin, $order->fresh(), 'Customer asked');

        $this->actingAs($user);
        Livewire::test(StorefrontOrders::class)
            ->call('openOrder', $order->order_code)
            ->assertSeeHtml('data-testid="order-detail-cashback-cancelled"')
            ->assertSee('Cashback cancelled — order was cancelled')
            ->assertDontSee('Cashback to be credited after delivery');
        $this->assertSame(0, WalletTransaction::query()->where('source', WalletTransactionSource::Reversal->value)->count());
    }

    public function test_reversal_reasons_name_the_refund_partial_refund_return_and_cancel_after_delivery(): void
    {
        [$userFull, $full] = $this->deliveredCashbackOrder('C3-R1');
        $this->refundAndApprove($full, 100000, 'c3-r1', 'manual');
        $this->assertReversalNote($userFull, "Cashback reversed — order {$full->order_code} was refunded");

        [$userPartial, $partial] = $this->deliveredCashbackOrder('C3-R2');
        $this->refundAndApprove($partial, 50000, 'c3-r2', 'manual');
        $this->assertReversalNote($userPartial, "Cashback reversed — order {$partial->order_code} was partially refunded");

        [$userReturn, $returned] = $this->deliveredCashbackOrder('C3-R3');
        $this->refundAndApprove($returned, 100000, 'c3-r3', 'delivery_failure');
        $this->assertReversalNote($userReturn, "Cashback reversed — order {$returned->order_code} was returned");

        [$userCancel, $cancelled] = $this->deliveredCashbackOrder('C3-R4');
        $this->refundAndApprove($cancelled, 100000, 'c3-r4', 'cancellation');
        $this->assertReversalNote($userCancel, "Cashback reversed — order {$cancelled->order_code} was cancelled after delivery");
    }

    public function test_a_partly_spent_cashback_is_reversed_with_a_partly_reversed_reason(): void
    {
        [$user, $order] = $this->deliveredCashbackOrder('C3-R5');
        app(WalletService::class)->debit($user, 8000, WalletTransactionSource::AdminAdjustment, 'spent-c3-r5', 'Spent');

        $this->refundAndApprove($order, 100000, 'c3-r5', 'manual');

        $row = WalletTransaction::query()->where('source', WalletTransactionSource::Reversal->value)->sole();
        $this->assertSame(2000, (int) $row->amount_paise);
        $this->assertSame("Cashback partly reversed — order {$order->order_code} was refunded (part of it was already spent)", $row->note);
        $this->assertStringNotContainsString('NB-REF', (string) $row->displayNote());
    }

    public function test_old_reversal_rows_without_a_reason_get_a_plain_fallback(): void
    {
        [$user, $order] = $this->deliveredCashbackOrder('C3-R6');
        $wallet = app(WalletService::class)->walletFor($user);
        $old = WalletTransaction::query()->create([
            'wallet_id' => $wallet->id,
            'type' => 'debit',
            'amount_paise' => 1000,
            'balance_after_paise' => 9000,
            'source' => WalletTransactionSource::Reversal,
            'order_id' => $order->id,
            'idempotency_key' => 'old-reversal-c3-r6',
            'note' => 'Cashback reversed for refund NB-REF-00001',
        ]);
        $blank = WalletTransaction::query()->create([
            'wallet_id' => $wallet->id,
            'type' => 'debit',
            'amount_paise' => 500,
            'balance_after_paise' => 8500,
            'source' => WalletTransactionSource::Reversal,
            'order_id' => $order->id,
            'idempotency_key' => 'old-reversal-c3-r6-b',
            'note' => null,
        ]);

        $expected = "Cashback reversed — order {$order->order_code} was refunded";
        $this->assertSame($expected, $old->displayNote());
        $this->assertSame($expected, $blank->displayNote());
    }

    public function test_reasons_show_in_the_customer_wallet_admin_views_and_follow_the_switch_for_customers_only(): void
    {
        [$user, $order] = $this->deliveredCashbackOrder('C3-R7');
        $this->refundAndApprove($order, 50000, 'c3-r7', 'manual');
        $reason = "Cashback reversed — order {$order->order_code} was partially refunded";
        $profile = $user->customerProfile;

        $this->actingAs($user);
        Livewire::test(StorefrontWallet::class)->assertSee($reason)->assertSeeHtml('data-testid="wallet-row-reason"');

        Livewire::actingAs($this->admin)->test(AdminCustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'wallet')
            ->assertSee($reason);
        Livewire::actingAs($this->superAdmin)->test(AdminOrderShow::class, ['order' => $order->fresh()])
            ->assertSee($reason);

        app(CashbackSettings::class)->update($this->admin, false, 0);

        $this->actingAs($user);
        Livewire::test(StorefrontWallet::class)
            ->assertDontSee($reason)
            ->assertDontSeeHtml('data-testid="wallet-row-reason"')
            ->assertSee('Wallet adjustment');
        Livewire::actingAs($this->admin)->test(AdminCustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'wallet')
            ->assertSee($reason);
        Livewire::actingAs($this->superAdmin)->test(AdminOrderShow::class, ['order' => $order->fresh()])
            ->assertSee($reason);
    }

    private function assertReversalNote(User $user, string $expected): void
    {
        $row = WalletTransaction::query()
            ->where('source', WalletTransactionSource::Reversal->value)
            ->whereHas('wallet', fn ($query) => $query->where('user_id', $user->id))
            ->sole();

        $this->assertSame($expected, $row->note);
        $this->assertSame($expected, $row->displayNote());
    }

    /**
     * @return array{0: User, 1: CustomerAddress}
     */
    private function customerWithCart(string $code, int $pricePaise): array
    {
        [$user, $profile] = $this->makeCustomer($code);
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Cap '.$code, 'cap-'.strtolower($code), $pricePaise);
        $this->stockProduct($product);
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        return [$user, $address];
    }

    /**
     * @return array{0: User, 1: Order}
     */
    private function deliveredCashbackOrder(string $code): array
    {
        [$user, $profile] = $this->makeCustomer($code);
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->makeProduct('Cashback '.$code, 'cashback-'.strtolower($code), self::CASHBACK_PRODUCT_PAISE, ProductCashbackType::Percent, 1000);
        $this->stockProduct($product);
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $order = $this->checkout($user, $address, 'key-'.$code);
        $this->deliver($order);

        return [$user, $order->fresh()];
    }

    private function refundAndApprove(Order $order, int $amountPaise, string $key, string $trigger): void
    {
        $refund = app(OrderRefundService::class)->requestRefund($this->admin, $order->fresh(), $amountPaise, 'Refund', $trigger, $key);
        app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $refund);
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
    private function makeProduct(string $name, string $slug, int $pricePaise, ProductCashbackType $type = ProductCashbackType::None, int $value = 0): array
    {
        $category = Category::query()->firstOrCreate(['slug' => 'c3-greens'], ['name' => 'Greens', 'is_active' => true]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'C3-'.strtoupper(substr(md5($slug), 0, 8)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $pricePaise + 1000,
            'selling_price_paise' => $pricePaise,
            'is_active' => true,
            'short_description' => $name,
            'cashback_type' => $type,
            'cashback_value' => $value,
        ]);

        $package = ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $pricePaise,
            'actual_price_paise' => $pricePaise + 1000,
            'is_default' => true,
            'display_order' => 1,
        ]);

        return [$product, $package];
    }

    private function stockProduct(Product $product): void
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'C3 Hub Area'], ['is_active' => true]);
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'C3 Hub'],
            [
                'store_code' => 'C3H01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500999',
                'email' => 'c3@naatibasket.test',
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
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'C3 Checkout Area'], ['is_active' => true]);
        $area->forceFill(['is_active' => true])->save();

        return ServiceArea::query()->firstOrCreate(
            ['area_id' => $area->id],
            ['pincode' => '560399', 'delivery_charge_paise' => 0, 'is_active' => true],
        )->fresh(['area.city']);
    }

    private function makeAddress(CustomerProfile $profile, ServiceArea $serviceArea): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Cap Customer',
            'recipient_mobile' => '+919876540099',
            'address_line_1' => '99 Cap Lane',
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
