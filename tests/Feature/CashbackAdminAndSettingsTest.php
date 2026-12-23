<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\ProductCashbackType;
use App\Enums\UnitOfMeasure;
use App\Enums\WalletTransactionSource;
use App\Livewire\Admin\Cashback\Index as AdminCashbackIndex;
use App\Livewire\Admin\Customers\Show as AdminCustomerShow;
use App\Livewire\Admin\Orders\Show as AdminOrderShow;
use App\Livewire\Admin\PartnerWorkspace\DeliveryShow;
use App\Livewire\Storefront\Cart as StorefrontCart;
use App\Livewire\Storefront\Checkout as StorefrontCheckout;
use App\Livewire\Storefront\OrderConfirmation as StorefrontOrderConfirmation;
use App\Livewire\Storefront\Orders as StorefrontOrders;
use App\Livewire\Storefront\Wallet as StorefrontWallet;
use App\Models\AdminAuditLog;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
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
use App\Services\OrderRefundService;
use App\Services\WalletService;
use App\Support\AdminNavigation;
use App\Support\PermissionRegistry;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Stage C2: the global cashback switch, the minimum order rule, the admin Cashback page, the customer wallet
 * summary and the storefront confirmation popup. Webview behaviour is covered in WhatsappWebviewStageW3Test.
 */
class CashbackAdminAndSettingsTest extends TestCase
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

    public function test_fixed_cashback_multiplies_by_packs_ordered_and_every_delivered_route_credits_exactly_once(): void
    {
        [$user, $profile] = $this->makeCustomer('C2-1');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$onion, $package] = $this->makeProduct('Onion 5 kg', 'c2-onion', ProductCashbackType::Fixed, 500);
        $this->stockProduct($onion);
        $wallets = app(WalletService::class);

        app(CartService::class)->add($user, $onion->id, $package->id, 8);
        $first = $this->checkout($user, $address, 'c2-first');
        $this->assertSame(4000, (int) $first->items()->sum('cashback_paise'), '8 packs x ₹5 = ₹40, not weight based.');

        $first->update(['delivery_status' => OrderDeliveryStatus::OutForDelivery]);
        $adminShow = Livewire::actingAs($this->superAdmin)->test(AdminOrderShow::class, ['order' => $first->fresh()]);
        $adminShow->call('markDelivered');
        $adminShow->call('markDelivered');
        $this->assertSame(4000, $wallets->balancePaise($user));
        $this->assertSame(1, WalletTransaction::query()->where('idempotency_key', OrderCashbackService::creditKey($first))->count());

        app(CartService::class)->add($user, $onion->id, $package->id, 8);
        $second = $this->checkout($user, $address, 'c2-second');
        $second->update(['delivery_status' => OrderDeliveryStatus::OutForDelivery]);
        $workspace = Livewire::actingAs($this->superAdmin)->test(DeliveryShow::class, ['delivery' => $second->order_code]);
        $workspace->call('markDelivered');
        $this->assertSame(8000, $wallets->balancePaise($user));
        $this->assertSame(1, WalletTransaction::query()->where('idempotency_key', OrderCashbackService::creditKey($second))->count());

        $this->assertSame(8000, (int) WalletTransaction::query()->where('source', WalletTransactionSource::Cashback->value)->sum('amount_paise'));
    }

    public function test_switch_off_snapshots_nothing_hides_cashback_from_customers_and_leaves_placed_orders_and_wallet_intact(): void
    {
        [$user, $profile] = $this->makeCustomer('C2-2');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$tomato, $package] = $this->makeProduct('Switch Tomato', 'c2-tomato', ProductCashbackType::Percent, 1000);
        $this->stockProduct($tomato);
        $wallets = app(WalletService::class);

        app(CartService::class)->add($user, $tomato->id, $package->id, 1);
        $placedWhileOn = $this->checkout($user, $address, 'c2-on');
        $this->assertSame(10000, (int) $placedWhileOn->items()->sum('cashback_paise'));

        app(CashbackSettings::class)->update($this->admin, false, 0);
        $this->assertFalse(CashbackSettings::enabled());

        app(CartService::class)->add($user, $tomato->id, $package->id, 1);
        $placedWhileOff = $this->checkout($user, $address, 'c2-off');
        $this->assertSame(0, (int) $placedWhileOff->items()->sum('cashback_paise'));

        $this->deliver($placedWhileOn);
        $this->assertSame(10000, $wallets->balancePaise($user), 'An order placed while the switch was on still credits.');

        $this->actingAs($user);
        Livewire::test(StorefrontWallet::class)
            ->assertSee('Wallet credit')
            ->assertDontSee('ashback');
        Livewire::test(StorefrontOrders::class)
            ->call('openOrder', $placedWhileOn->order_code)
            ->assertDontSee('ashback')
            ->assertDontSeeHtml('data-testid="order-detail-cashback"');
        session(['storefront.confirmed_order_code' => $placedWhileOn->order_code]);
        Livewire::test(StorefrontOrderConfirmation::class)
            ->assertDontSeeHtml('data-testid="cashback-popup"')
            ->assertDontSee('ashback');

        $refund = app(OrderRefundService::class)->requestRefund($this->admin, $placedWhileOn->fresh(), self::PRICE_PAISE, 'Return', 'manual', 'c2-off-refund');
        app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $refund);
        $this->assertSame(1, WalletTransaction::query()->where('source', WalletTransactionSource::Reversal->value)->count(), 'Reversals keep working with the switch off.');
        $this->assertSame(0, $wallets->balancePaise($user));

        $wallets->credit($user, 25000, WalletTransactionSource::Refund, 'c2-off-refund-credit', 'Refund to wallet');
        $wallets->debit($user, 5000, WalletTransactionSource::OrderPayment, 'c2-off-spend', 'Spent');
        $this->assertSame(20000, $wallets->balancePaise($user));
    }

    public function test_minimum_order_rule_compares_the_items_total_without_delivery(): void
    {
        [$user, $profile] = $this->makeCustomer('C2-3');
        $address = $this->makeAddress($profile, $this->makeServiceArea(3500));
        [$tomato, $package] = $this->makeProduct('Minimum Tomato', 'c2-min-tomato', ProductCashbackType::Percent, 1000);
        $this->stockProduct($tomato);

        $this->setMinimumOrder(self::PRICE_PAISE);
        app(CartService::class)->add($user, $tomato->id, $package->id, 1);
        $atMinimum = $this->checkout($user, $address, 'c2-at');
        $this->assertSame(10000, (int) $atMinimum->items()->sum('cashback_paise'), 'An items total equal to the minimum earns cashback.');

        $this->setMinimumOrder(self::PRICE_PAISE + 100);
        app(CartService::class)->add($user, $tomato->id, $package->id, 1);
        $below = $this->checkout($user, $address, 'c2-below');
        $this->assertSame(self::PRICE_PAISE + 3500, (int) $below->payable_amount_paise);
        $this->assertSame(0, (int) $below->items()->sum('cashback_paise'), 'The delivery fee does not count toward the minimum.');

        $this->setMinimumOrder(self::PRICE_PAISE + 100);
        app(CartService::class)->add($user, $tomato->id, $package->id, 2);
        $above = $this->checkout($user, $address, 'c2-above');
        $this->assertSame(20000, (int) $above->items()->sum('cashback_paise'));

        $this->setMinimumOrder(0);
        app(CartService::class)->add($user, $tomato->id, $package->id, 1);
        $this->assertSame(10000, (int) $this->checkout($user, $address, 'c2-none')->items()->sum('cashback_paise'), '0 means no minimum.');
    }

    public function test_add_more_hint_shows_only_when_enabled_a_minimum_is_set_cashback_items_are_in_the_cart_and_the_total_is_short(): void
    {
        [$user, $profile] = $this->makeCustomer('C2-4');
        $this->makeAddress($profile, $this->makeServiceArea());
        [$tomato, $tomatoPackage] = $this->makeProduct('Hint Tomato', 'c2-hint-tomato', ProductCashbackType::Percent, 1000);
        [$plain, $plainPackage] = $this->makeProduct('Hint Plain', 'c2-hint-plain');
        $this->stockProduct($tomato);
        $this->stockProduct($plain);
        $this->actingAs($user);

        app(CartService::class)->add($user, $plain->id, $plainPackage->id, 1);
        $this->setMinimumOrder(250000);
        Livewire::test(StorefrontCart::class)->assertDontSeeHtml('data-testid="cashback-minimum-hint"');

        app(CartService::class)->add($user, $tomato->id, $tomatoPackage->id, 1);
        Livewire::test(StorefrontCart::class)
            ->assertSeeHtml('data-testid="cashback-minimum-hint"')
            ->assertSeeHtml('<b>₹500</b> more to earn cashback');
        $this->assertSame(
            ['minimum_paise' => 250000, 'shortfall_paise' => 100000],
            app(OrderCashbackService::class)->minimumHintFor($user, 150000),
        );

        app(CartService::class)->add($user, $tomato->id, $tomatoPackage->id, 1);
        Livewire::test(StorefrontCart::class)->assertDontSeeHtml('data-testid="cashback-minimum-hint"');

        $this->setMinimumOrder(0);
        $this->assertNull(app(OrderCashbackService::class)->minimumHintFor($user, 1));

        $this->setMinimumOrder(900000);
        $this->assertNotNull(app(OrderCashbackService::class)->minimumHintFor($user, 1));
        app(CashbackSettings::class)->update($this->admin, false, 900000);
        Livewire::test(StorefrontCart::class)->assertDontSeeHtml('data-testid="cashback-minimum-hint"');
    }

    public function test_cashback_settings_need_the_manage_permission_validate_and_are_audited(): void
    {
        $this->assertTrue(CashbackSettings::enabled(), 'Cashback defaults to on.');
        $this->assertSame(0, CashbackSettings::minimumOrderPaise());

        $support = $this->makeStaff(AdminRole::SupportStaff);
        try {
            app(CashbackSettings::class)->update($support, false, 0);
            $this->fail('A user without cashback.manage must not change the settings.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertTrue(CashbackSettings::enabled());

        try {
            app(CashbackSettings::class)->update($this->admin, true, -1);
            $this->fail('A negative minimum must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('minimum_order_rupees', $exception->errors());
        }

        app(CashbackSettings::class)->update($this->admin, false, 25000);
        $this->assertFalse(CashbackSettings::enabled());
        $this->assertSame(25000, CashbackSettings::minimumOrderPaise());
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'settings.cashback_disabled')->count());
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'settings.cashback_min_order_updated')->count());

        app(CashbackSettings::class)->update($this->admin, false, 25000);
        $this->assertSame(2, AdminAuditLog::query()->count(), 'Saving unchanged values writes no audit row.');

        app(CashbackSettings::class)->update($this->admin, true, 25000);
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'settings.cashback_enabled')->count());
        $this->assertSame('1', SystemSetting::query()->where('key', CashbackSettings::KEY_ENABLED)->value('value'));
    }

    public function test_cashback_permissions_are_seeded_for_the_expected_roles_and_the_page_is_guarded(): void
    {
        $this->assertContains('cashback.view', PermissionRegistry::allNames());
        $this->assertContains('cashback.manage', PermissionRegistry::allNames());

        foreach ([AdminRole::Admin, AdminRole::AccountsStaff, AdminRole::SuperAdmin] as $role) {
            $user = $this->makeStaff($role);
            $this->assertTrue($user->can('cashback.view'), $role->value);
            $this->assertTrue($user->can('cashback.manage'), $role->value);
        }

        $support = $this->makeStaff(AdminRole::SupportStaff);
        $this->assertFalse($support->can('cashback.view'));
        Livewire::actingAs($support)->test(AdminCashbackIndex::class)->assertForbidden();
        $this->actingAs($support)->get(route('admin.cashback.index'))->assertForbidden();

        $viewer = $this->makeStaff(AdminRole::SupportStaff);
        $viewer->givePermissionTo('cashback.view');
        Livewire::actingAs($viewer)->test(AdminCashbackIndex::class)
            ->assertOk()
            ->call('saveSettings')
            ->assertForbidden();

        $this->actingAs($this->accountsStaff)->get(route('admin.cashback.index'))->assertOk()->assertSee('data-testid="admin-cashback-page"', false);
        $item = collect(AdminNavigation::groups())->pluck('items')->flatten(1)->firstWhere('label', 'Cashback');
        $this->assertNotNull($item);
        $this->assertSame('admin.cashback.index', $item['route']);
        $this->assertTrue(AdminNavigation::isVisibleTo($this->accountsStaff, $item));
        $this->assertFalse(AdminNavigation::isVisibleTo($support, $item));
    }

    public function test_cashback_settings_open_in_a_popup_for_managers_and_view_only_users_see_the_status_line(): void
    {
        app(CashbackSettings::class)->update($this->admin, true, 30000);

        Livewire::actingAs($this->accountsStaff)->test(AdminCashbackIndex::class)
            ->assertSeeHtml('data-testid="cashback-settings-button"')
            ->assertSeeHtml("=== 'cashback-settings-modal'")
            ->assertSee('Cashback: On · Minimum ₹300')
            ->set('minimumOrderRupees', '999')
            ->call('openSettings')
            ->assertDispatched('open-modal', 'cashback-settings-modal')
            ->assertSet('minimumOrderRupees', '300');

        $viewer = $this->makeStaff(AdminRole::SupportStaff);
        $viewer->givePermissionTo('cashback.view');

        Livewire::actingAs($viewer)->test(AdminCashbackIndex::class)
            ->assertOk()
            ->assertSee('Cashback: On · Minimum ₹300')
            ->assertDontSeeHtml('data-testid="cashback-settings-button"')
            ->assertDontSeeHtml('cashback-settings-modal');

        Livewire::actingAs($viewer)->test(AdminCashbackIndex::class)->call('openSettings')->assertForbidden();
        $this->assertSame(30000, CashbackSettings::minimumOrderPaise());
    }

    public function test_saving_cashback_settings_closes_the_popup_and_a_validation_error_keeps_it_open(): void
    {
        $auditBefore = AdminAuditLog::query()->count();

        Livewire::actingAs($this->accountsStaff)->test(AdminCashbackIndex::class)
            ->call('openSettings')
            ->set('minimumOrderRupees', '-5')
            ->call('saveSettings')
            ->assertHasErrors(['minimumOrderRupees'])
            ->assertNotDispatched('close-modal')
            ->set('minimumOrderRupees', '120')
            ->call('saveSettings')
            ->assertHasNoErrors()
            ->assertDispatched('close-modal', 'cashback-settings-modal')
            ->assertDispatched('naati-toast')
            ->assertSee('Cashback: On · Minimum ₹120');

        $this->assertSame(12000, CashbackSettings::minimumOrderPaise());
        $this->assertGreaterThan($auditBefore, AdminAuditLog::query()->count());
    }

    public function test_cashback_page_saves_settings_and_shows_ledger_totals_and_the_product_table(): void
    {
        [$userA, $profileA] = $this->makeCustomer('C2-7A');
        [$userB, $profileB] = $this->makeCustomer('C2-7B');
        $serviceArea = $this->makeServiceArea();
        $addressA = $this->makeAddress($profileA, $serviceArea);
        $addressB = $this->makeAddress($profileB, $serviceArea);
        [$percent, $percentPackage] = $this->makeProduct('Page Tomato', 'c2-page-tomato', ProductCashbackType::Percent, 1000);
        [$fixed, $fixedPackage] = $this->makeProduct('Page Onion', 'c2-page-onion', ProductCashbackType::Fixed, 500);
        [$plain] = $this->makeProduct('Page Plain', 'c2-page-plain');
        foreach ([$percent, $fixed, $plain] as $product) {
            $this->stockProduct($product);
        }

        app(CartService::class)->add($userA, $percent->id, $percentPackage->id, 1);
        $delivered = $this->checkout($userA, $addressA, 'c2-page-a');
        $this->deliver($delivered);
        $refund = app(OrderRefundService::class)->requestRefund($this->admin, $delivered->fresh(), 50000, 'Half back', 'manual', 'c2-page-refund');
        app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $refund);

        app(CartService::class)->add($userB, $fixed->id, $fixedPackage->id, 3);
        $pending = $this->checkout($userB, $addressB, 'c2-page-b');
        $this->assertSame(1500, (int) $pending->items()->sum('cashback_paise'));

        $credited = (int) WalletTransaction::query()->where('source', WalletTransactionSource::Cashback->value)->sum('amount_paise');
        $reversed = (int) WalletTransaction::query()->where('source', WalletTransactionSource::Reversal->value)->sum('amount_paise');
        $this->assertSame(10000, $credited);
        $this->assertSame(5000, $reversed);

        $component = Livewire::actingAs($this->accountsStaff)->test(AdminCashbackIndex::class)->assertOk();
        $totals = $component->viewData('totals');
        $this->assertSame($credited, $totals['credited_paise']);
        $this->assertSame($reversed, $totals['reversed_paise']);
        $this->assertSame($credited - $reversed, $totals['net_paise']);
        $this->assertSame(1500, $totals['pending_paise']);
        $this->assertSame(5000, $totals['wallet_balance_paise']);
        $component->assertSeeHtml('data-testid="cashback-total-credited"')->assertSee('10%')->assertSee('₹5 / unit');

        $names = fn () => $component->viewData('products')->getCollection()->pluck('name')->all();
        $this->assertSame(['Page Onion', 'Page Plain', 'Page Tomato'], $names());
        $component->set('cashbackFilter', 'set');
        $this->assertSame(['Page Onion', 'Page Tomato'], $names());
        $component->set('cashbackFilter', 'not_set');
        $this->assertSame(['Page Plain'], $names());
        $component->set('cashbackFilter', 'all')->set('search', 'Tomato');
        $this->assertSame(['Page Tomato'], $names());
        $tomatoRow = $component->viewData('products')->getCollection()->first();
        $this->assertSame(1, (int) $tomatoRow->cashback_orders_count);
        $this->assertSame(10000, (int) $tomatoRow->cashback_credited_paise);

        $component->set('search', '')->set('cashbackEnabled', false)->set('minimumOrderRupees', '250.50')->call('saveSettings')->assertHasNoErrors();
        $this->assertFalse(CashbackSettings::enabled());
        $this->assertSame(25050, CashbackSettings::minimumOrderPaise());
        $component->set('minimumOrderRupees', '-5')->call('saveSettings')->assertHasErrors(['minimumOrderRupees']);
        $this->assertSame(25050, CashbackSettings::minimumOrderPaise());
    }

    public function test_admin_customer_wallet_tab_shows_the_five_summary_cards(): void
    {
        [$user, $profile] = $this->makeCustomer('C2-8');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$tomato, $package] = $this->makeProduct('Wallet Tab Tomato', 'c2-tab-tomato', ProductCashbackType::Percent, 1000);
        $this->stockProduct($tomato);
        $wallets = app(WalletService::class);

        app(CartService::class)->add($user, $tomato->id, $package->id, 1);
        $order = $this->checkout($user, $address, 'c2-tab');
        $this->deliver($order);
        $refund = app(OrderRefundService::class)->requestRefund($this->admin, $order->fresh(), 50000, 'Half back', 'manual', 'c2-tab-refund');
        app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $refund);
        $wallets->credit($user, 7000, WalletTransactionSource::Refund, 'c2-tab-refund-credit', 'Refund to wallet');
        $wallets->debit($user, 2000, WalletTransactionSource::OrderPayment, 'c2-tab-spend', 'Spent');

        $component = Livewire::actingAs($this->admin)
            ->test(AdminCustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'wallet')
            ->assertSeeHtml('data-testid="admin-wallet-summary"')
            ->assertSeeHtml('data-testid="admin-wallet-balance"')
            ->assertSeeHtml('data-testid="admin-wallet-cashback-earned"')
            ->assertSeeHtml('data-testid="admin-wallet-cashback-reversed"')
            ->assertSeeHtml('data-testid="admin-wallet-spent"')
            ->assertSeeHtml('data-testid="admin-wallet-refunded"');

        $this->assertSame([
            'balance_paise' => 10000 - 5000 + 7000 - 2000,
            'cashback_earned_paise' => 10000,
            'cashback_reversed_paise' => 5000,
            'spent_paise' => 2000,
            'refunded_paise' => 7000,
        ], $component->viewData('walletSummary'));
    }

    public function test_storefront_confirmation_popup_renders_once_per_order_only_for_the_owner_and_only_with_cashback(): void
    {
        [$user, $profile] = $this->makeCustomer('C2-9');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$tomato, $tomatoPackage] = $this->makeProduct('Popup Tomato', 'c2-popup-tomato', ProductCashbackType::Percent, 1000);
        [$plain, $plainPackage] = $this->makeProduct('Popup Plain', 'c2-popup-plain');
        $this->stockProduct($tomato);
        $this->stockProduct($plain);

        app(CartService::class)->add($user, $tomato->id, $tomatoPackage->id, 1);
        $earning = $this->checkout($user, $address, 'c2-popup-a');
        app(CartService::class)->add($user, $plain->id, $plainPackage->id, 1);
        $none = $this->checkout($user, $address, 'c2-popup-b');

        $this->actingAs($user);
        session(['storefront.confirmed_order_code' => $earning->order_code]);
        $html = Livewire::test(StorefrontOrderConfirmation::class)
            ->assertSeeHtml('data-testid="cashback-popup"')
            ->assertSeeHtml('data-reference="'.$earning->order_code.'"')
            ->assertSee("You'll earn ₹100 cashback!", false)
            ->assertSee('Credited to your wallet once your order is delivered')
            ->assertSeeHtml('data-testid="cashback-popup-close"')
            ->assertSeeHtml('aria-label="Close"')
            ->assertSeeHtml('data-testid="cashback-popup-wallet"')
            ->assertSee('Check your balance in your wallet')
            ->assertDontSee('View my wallet')
            ->assertDontSeeHtml('cashback-popup__btn')
            ->html();
        $this->assertStringContainsString('href="'.route('storefront.wallet').'"', $html);
        $this->assertStringNotContainsString('data-testid="cashback-popup"', $this->confirmationHtml($user, $none));

        [$other] = $this->makeCustomer('C2-9B');
        $this->actingAs($other);
        session(['storefront.confirmed_order_code' => $earning->order_code]);
        Livewire::test(StorefrontOrderConfirmation::class)->assertNotFound();
    }

    public function test_storefront_order_details_show_pending_then_credited_cashback(): void
    {
        [$user, $profile] = $this->makeCustomer('C2-10');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$tomato, $package] = $this->makeProduct('Detail Tomato', 'c2-detail-tomato', ProductCashbackType::Percent, 1000);
        $this->stockProduct($tomato);
        app(CartService::class)->add($user, $tomato->id, $package->id, 1);
        $order = $this->checkout($user, $address, 'c2-detail');

        $this->actingAs($user);
        Livewire::test(StorefrontOrders::class)
            ->call('openOrder', $order->order_code)
            ->assertSeeHtml('data-testid="order-detail-cashback"')
            ->assertSee('Cashback to be credited after delivery')
            ->assertSee('₹100');

        $this->deliver($order);
        Livewire::test(StorefrontOrders::class)
            ->call('openOrder', $order->order_code)
            ->assertSee('Cashback credited')
            ->assertDontSee('Cashback to be credited after delivery');
    }

    public function test_storefront_checkout_shows_the_hint_for_the_current_items_total(): void
    {
        [$user, $profile] = $this->makeCustomer('C2-11');
        $address = $this->makeAddress($profile, $this->makeServiceArea());
        [$tomato, $package] = $this->makeProduct('Checkout Tomato', 'c2-checkout-tomato', ProductCashbackType::Percent, 1000);
        $this->stockProduct($tomato);
        app(CartService::class)->add($user, $tomato->id, $package->id, 1);
        $this->setMinimumOrder(130000);

        Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $address->id)
            ->assertSeeHtml('data-testid="cashback-minimum-hint"')
            ->assertSeeHtml('<b>₹300</b> more to earn cashback');

        $this->setMinimumOrder(self::PRICE_PAISE);
        Livewire::actingAs($user)->test(StorefrontCheckout::class)
            ->set('customerAddressId', $address->id)
            ->assertDontSeeHtml('data-testid="cashback-minimum-hint"');
    }

    private function confirmationHtml(User $user, Order $order): string
    {
        $this->actingAs($user);
        session(['storefront.confirmed_order_code' => $order->order_code]);

        return Livewire::test(StorefrontOrderConfirmation::class)->html();
    }

    private function setMinimumOrder(int $paise): void
    {
        app(CashbackSettings::class)->update($this->admin, CashbackSettings::enabled(), $paise);
    }

    private function deliver(Order $order): void
    {
        $order->update(['delivery_status' => OrderDeliveryStatus::OutForDelivery]);
        app(OrderDeliveryService::class)->markDelivered($this->superAdmin, $order->fresh(), 'Handed over');
    }

    private function checkout(User $user, CustomerAddress $address, string $key): Order
    {
        return app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'payment_method' => OrderPaymentMethod::Upi->value,
            'idempotency_key' => $key,
            'use_wallet' => false,
        ]);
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
        $category = Category::query()->firstOrCreate(['slug' => 'c2-greens'], ['name' => 'Greens', 'is_active' => true]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'C2-'.strtoupper(substr(md5($slug), 0, 8)),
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
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'C2 Hub Area'], ['is_active' => true]);
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'C2 Hub'],
            [
                'store_code' => 'C2H01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500888',
                'email' => 'c2@naatibasket.test',
                'address' => 'Test Rd',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ],
        );

        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => $product->id],
            ['quantity_on_hand' => '200.000', 'reserved_quantity' => '0.000', 'is_active' => true],
        );
    }

    private function makeServiceArea(int $deliveryChargePaise = 0): ServiceArea
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $city->forceFill(['is_active' => true])->save();
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'C2 Checkout Area'], ['is_active' => true]);
        $area->forceFill(['is_active' => true])->save();

        return ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '5606'.str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT),
            'delivery_charge_paise' => $deliveryChargePaise,
            'is_active' => true,
        ])->fresh(['area.city']);
    }

    private function makeAddress(CustomerProfile $profile, ServiceArea $serviceArea): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Basket Customer',
            'recipient_mobile' => '+919876540099',
            'address_line_1' => '99 Basket Lane',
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
