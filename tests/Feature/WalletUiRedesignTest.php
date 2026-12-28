<?php

namespace Tests\Feature;

use App\Enums\CustomerType;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductCashbackType;
use App\Enums\WalletTransactionSource;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\CashbackSettings;
use App\Services\ReferralSettings;
use App\Services\WalletService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WalletUiRedesignTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Super Admin');
    }

    public function test_money_formatter_formats_whole_rupees_and_paise_consistently(): void
    {
        $this->assertSame('₹0', WalletService::formatPaise(0));
        $this->assertSame('₹130', WalletService::formatPaise(13000));
        $this->assertSame('₹130.50', WalletService::formatPaise(13050));
        $this->assertSame('₹130.05', WalletService::formatPaise(13005));
        $this->assertSame('-₹50', WalletService::formatPaise(-5000));
        $this->assertSame('-₹50.25', WalletService::formatPaise(-5025));
    }

    public function test_storefront_wallet_includes_header_layout_stylesheet_and_identical_mirrors(): void
    {
        $this->assertSame(
            file_get_contents(resource_path('storefront/css/wallet.css')),
            file_get_contents(public_path('storefront/css/wallet.css')),
        );
        $this->assertSame(
            file_get_contents(resource_path('storefront/js/pages/wallet.js')),
            file_get_contents(public_path('storefront/js/pages/wallet.js')),
        );

        [$user] = $this->makeCustomer('UI2-HDR');

        $this->actingAs($user)
            ->get(route('storefront.wallet'))
            ->assertOk()
            ->assertSee('id="site-header"', false)
            ->assertSee('storefront/css/wallet.css', false)
            ->assertSee('storefront/js/pages/wallet.js', false)
            ->assertSee('data-testid="wallet-empty"', false)
            ->assertSee('Your wallet is empty')
            ->assertSee('Start shopping');
    }

    public function test_pending_and_cancelled_cashback_are_separated_and_collapsed_above_three(): void
    {
        app(CashbackSettings::class)->update($this->admin, true, 0);
        [$user, $profile] = $this->makeCustomer('UI2-PEND');
        $address = $this->makeAddress($profile);
        $product = $this->makeProduct();

        // Only cancelled cashback orders (4 cancelled, 0 pending)
        for ($i = 1; $i <= 4; $i++) {
            $order = Order::query()->create([
                'order_code' => 'NB-CANC-'.$i,
                'customer_profile_id' => $profile->id,
                'customer_address_id' => $address->id,
                'service_area_id' => $address->service_area_id,
                'delivery_address_snapshot' => ['recipient_name' => $user->name, 'address_line_1' => '1st Rd', 'city' => 'Bengaluru', 'pincode' => '560038'],
                'order_status' => OrderStatus::Cancelled,
                'payment_status' => OrderPaymentStatus::Paid,
                'subtotal_paise' => 10000,
                'payable_amount_paise' => 10000,
                'source_channel' => 'storefront',
                'placed_at' => now(),
                'cancelled_at' => now(),
            ]);
            OrderItem::query()->create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_name_snapshot' => $product->name,
                'unit_quantity_snapshot' => 1,
                'unit_of_measure_snapshot' => 'kg',
                'unit_price_paise' => 10000,
                'quantity' => '1.000',
                'line_subtotal_paise' => 10000,
                'net_line_paise' => 10000,
                'cashback_paise' => 2500,
            ]);
        }

        // Pending section must NOT appear when only cancelled exists; Cancelled section must be collapsed (<details>)
        $this->actingAs($user)
            ->get(route('storefront.wallet'))
            ->assertOk()
            ->assertDontSee('data-testid="wallet-pending-cashback"', false)
            ->assertSee('data-testid="wallet-cancelled-cashback"', false)
            ->assertSee('Cancelled cashback (4)')
            ->assertSee('class="wallet-cancelled-card__details"', false);
    }

    public function test_filters_month_grouping_and_program_switches_on_storefront_and_webview(): void
    {
        app(CashbackSettings::class)->update($this->admin, true, 0);
        app(ReferralSettings::class)->update($this->admin, [
            'enabled' => true,
            'referrer_reward_paise' => 5000,
            'referred_reward_paise' => 2500,
            'min_first_order_paise' => 0,
            'max_rewards_per_referrer' => 0,
            'share_message' => '',
        ]);

        [$user] = $this->makeCustomer('UI2-FLT');
        [$other] = $this->makeCustomer('UI2-OTHER');

        $wallets = app(WalletService::class);
        $txCb = $wallets->credit($user, 13050, WalletTransactionSource::Cashback, 'ui2-cb-1', 'Cashback');
        $txRef = $wallets->credit($user, 5000, WalletTransactionSource::Referral, 'ui2-ref-1', 'Friend order delivered');
        $txPay = $wallets->debit($user, 3000, WalletTransactionSource::OrderPayment, 'ui2-pay-1', 'Used on order');
        $txRefund = $wallets->credit($user, 2000, WalletTransactionSource::Refund, 'ui2-refd-1', 'Refund to wallet');
        $wallets->credit($other, 99900, WalletTransactionSource::AdminAdjustment, 'ui2-other-1', 'Other user');

        // Move one transaction to previous month using raw DB update for month-grouping test
        WalletTransaction::withoutEvents(function () use ($txCb): void {
            WalletTransaction::query()->whereKey($txCb->id)->update([
                'created_at' => Carbon::parse('2026-11-10 10:00:00', 'Asia/Kolkata'),
            ]);
        });
        WalletTransaction::withoutEvents(function () use ($txRef, $txPay, $txRefund): void {
            WalletTransaction::query()->whereIn('id', [$txRef->id, $txPay->id, $txRefund->id])->update([
                'created_at' => Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'),
            ]);
        });

        // All filter: shows month headings, stats, Refer & Earn button, and formatted amounts
        $this->actingAs($user)
            ->get(route('storefront.wallet'))
            ->assertOk()
            ->assertSee('₹170.50')
            ->assertSee('November 2026')
            ->assertSee('December 2026')
            ->assertSee('Cashback earned')
            ->assertSee('Referral rewards')
            ->assertSee('Used on orders')
            ->assertSee('data-testid="wallet-refer-link"', false)
            ->assertDontSee('₹999');

        // ?filter=spent shows only debit
        $this->actingAs($user)
            ->get(route('storefront.wallet', ['filter' => 'spent']))
            ->assertOk()
            ->assertSee('Paid from wallet')
            ->assertDontSee('November 2026')
            ->assertDontSee('Friend order delivered')
            ->assertDontSee('Refund to wallet');

        // ?filter=refunds shows only refunds
        $this->actingAs($user)
            ->get(route('storefront.wallet', ['filter' => 'refunds']))
            ->assertOk()
            ->assertSee('Refund to wallet')
            ->assertDontSee('Paid from wallet')
            ->assertDontSee('November 2026')
            ->assertDontSee('Friend order delivered');

        // ?filter=earned shows credits (cashback, referral) and not debits
        $this->actingAs($user)
            ->get(route('storefront.wallet', ['filter' => 'earned']))
            ->assertOk()
            ->assertSee('Cashback earned')
            ->assertSee('Referral reward')
            ->assertDontSee('Paid from wallet');

        // Turn off both cashback and referral -> buttons, stats, and word "cashback" hidden
        app(CashbackSettings::class)->update($this->admin, false, 0);
        app(ReferralSettings::class)->update($this->admin, [
            'enabled' => false,
            'referrer_reward_paise' => 5000,
            'referred_reward_paise' => 2500,
            'min_first_order_paise' => 0,
            'max_rewards_per_referrer' => 0,
            'share_message' => '',
        ]);

        $this->actingAs($user)
            ->get(route('storefront.wallet'))
            ->assertOk()
            ->assertDontSee('data-testid="wallet-refer-link"', false)
            ->assertDontSee('Cashback earned')
            ->assertDontSee('ashback');

        // Stateless /m/{token}/wallet: owner-only, includes webview wallet.css, respects off switches
        $mToken = app(\App\Services\WhatsAppLinkToken::class)->issue((string) $user->mobile_number);
        $this->get('/m/'.$mToken.'/wallet')
            ->assertOk()
            ->assertSee('webview/css/wallet.css', false)
            ->assertSee('₹170.50')
            ->assertDontSee('₹999')
            ->assertDontSee('Refer &amp; Earn', false)
            ->assertDontSee('Cashback earned');
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create();
        $profile = CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => $code,
            'full_name' => $user->name,
            'mobile_number' => '98765'.random_int(10000, 99999),
            'email' => $user->email,
            'account_status' => 'active',
            'customer_type' => CustomerType::cases()[0],
        ]);

        return [$user, $profile];
    }

    private function makeAddress(CustomerProfile $profile): CustomerAddress
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Wallet Area'], ['is_active' => true]);
        $sa = ServiceArea::query()->firstOrCreate(['area_id' => $area->id, 'pincode' => '560038'], ['delivery_charge_paise' => 0, 'is_active' => true]);

        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => 'home',
            'recipient_name' => $profile->user->name ?? 'Customer',
            'recipient_mobile' => '9876500111',
            'address_line_1' => '1st Rd',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $sa->id,
            'pincode' => '560038',
            'is_default' => true,
        ]);
    }

    private function makeProduct(): Product
    {
        $cat = Category::query()->firstOrCreate(['slug' => 'ui2-veg'], ['name' => 'UI2 Veg', 'is_active' => true]);

        return Product::query()->create([
            'name' => 'UI2 Tomato',
            'slug' => 'ui2-tomato-'.uniqid(),
            'sku' => 'SKU-UI2-'.uniqid(),
            'category_id' => $cat->id,
            'unit_label' => '1 kg',
            'unit_quantity' => 1,
            'unit_of_measure' => 'kg',
            'actual_price_paise' => 12000,
            'selling_price_paise' => 10000,
            'cashback_type' => ProductCashbackType::Percent,
            'cashback_value' => 2500,
            'is_active' => true,
            'is_published' => true,
        ]);
    }
}
