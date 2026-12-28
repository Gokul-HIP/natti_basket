<?php

namespace Tests\Feature;

use App\Enums\CustomerType;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductCashbackType;
use App\Enums\WalletTransactionSource;
use App\Livewire\Storefront\Wallet as StorefrontWallet;
use App\Livewire\Webview\Wallet as WebviewWallet;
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
use App\Services\WalletService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class WalletLivewireFiltersTest extends TestCase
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

    public function test_storefront_wallet_filters_livewire_state_url_and_invalid_fallback(): void
    {
        [$user] = $this->makeCustomer('UI3-SF-FLT');
        $wallets = app(WalletService::class);

        $wallets->credit($user, 10100, WalletTransactionSource::Cashback, 'ui3-cb-1', 'Cashback credit');
        $wallets->credit($user, 5100, WalletTransactionSource::Referral, 'ui3-ref-1', 'Referral bonus');
        $wallets->debit($user, 3100, WalletTransactionSource::OrderPayment, 'ui3-pay-1', 'Order spend');
        $wallets->credit($user, 2100, WalletTransactionSource::Refund, 'ui3-rfd-1', 'Order refund');

        $this->actingAs($user);

        $component = Livewire::test(StorefrontWallet::class)
            ->assertSet('filter', 'all')
            ->assertSet('loadedPages', 1)
            ->assertDontSee('?filter=', false)
            ->assertSeeHtml('role="tablist"')
            ->assertSeeHtml('wire:click="setFilter(\'earned\')"')
            ->assertSeeHtml('wire:key="wallet-faq-details"')
            ->assertSeeHtml('wire:ignore.self')
            ->assertSeeHtml('<svg')
            ->assertSee('Paid from wallet')
            ->assertSee('Refund to wallet')
            ->assertSee('₹21');
        $this->assertSame(4, substr_count($component->html(), 'data-testid="wallet-row"'));

        $component->call('setFilter', 'earned')
            ->assertSet('filter', 'earned')
            ->assertSet('loadedPages', 1)
            ->assertDontSee('Paid from wallet')
            ->assertDontSee('₹21');
        $this->assertSame(2, substr_count($component->html(), 'data-testid="wallet-row"'));

        $component->call('setFilter', 'spent')
            ->assertSet('filter', 'spent')
            ->assertSee('Paid from wallet')
            ->assertDontSee('Refund to wallet')
            ->assertDontSee('₹21');
        $this->assertSame(1, substr_count($component->html(), 'data-testid="wallet-row"'));

        $component->call('setFilter', 'refunds')
            ->assertSet('filter', 'refunds')
            ->assertSee('Refund to wallet')
            ->assertSee('₹21')
            ->assertDontSee('Paid from wallet');
        $this->assertSame(1, substr_count($component->html(), 'data-testid="wallet-row"'));

        $component->set('filter', 'bogus-value')
            ->assertSet('filter', 'all')
            ->assertSee('Paid from wallet')
            ->assertSee('Refund to wallet');
        $this->assertSame(4, substr_count($component->html(), 'data-testid="wallet-row"'));
    }

    public function test_url_query_binds_filter_on_initial_mount(): void
    {
        [$user] = $this->makeCustomer('UI3-URL-MOUNT');
        $wallets = app(WalletService::class);
        $wallets->credit($user, 8100, WalletTransactionSource::Cashback, 'ui3-url-1', 'Earned item');
        $wallets->debit($user, 2100, WalletTransactionSource::OrderPayment, 'ui3-url-2', 'Spent item');

        $this->actingAs($user)
            ->get(route('storefront.wallet', ['filter' => 'earned']))
            ->assertOk()
            ->assertDontSee('Paid from wallet');

        $this->actingAs($user);

        $component = Livewire::withQueryParams(['filter' => 'spent'])
            ->test(StorefrontWallet::class)
            ->assertSet('filter', 'spent')
            ->assertSee('Paid from wallet');
        $this->assertSame(1, substr_count($component->html(), 'data-testid="wallet-row"'));
    }

    public function test_load_more_appends_without_duplicating_month_headings_and_resets_on_filter_change(): void
    {
        [$user] = $this->makeCustomer('UI3-LOAD-MORE');
        $wallets = app(WalletService::class);

        $december = Carbon::parse('2026-12-15 12:00:00', 'Asia/Kolkata');

        for ($i = 1; $i <= 20; $i++) {
            $tx = $wallets->credit(
                $user,
                1000,
                WalletTransactionSource::Cashback,
                'ui3-lm-'.$i,
                'Tx #'.$i
            );
            WalletTransaction::withoutEvents(function () use ($tx, $december, $i): void {
                WalletTransaction::query()->whereKey($tx->id)->update([
                    'created_at' => $december->copy()->subMinutes($i),
                ]);
            });
        }

        $this->actingAs($user);

        $component = Livewire::test(StorefrontWallet::class)
            ->assertSee('data-testid="wallet-pagination"', false)
            ->assertSee('data-testid="wallet-load-more"', false);

        $htmlPage1 = $component->html();
        $this->assertSame(15, substr_count($htmlPage1, 'data-testid="wallet-row"'));
        $this->assertSame(1, substr_count($htmlPage1, 'December 2026'));

        $component->call('loadMore')
            ->assertSet('loadedPages', 2)
            ->assertDontSee('data-testid="wallet-load-more"', false);

        $htmlPage2 = $component->html();
        $this->assertSame(20, substr_count($htmlPage2, 'data-testid="wallet-row"'));
        $this->assertSame(1, substr_count($htmlPage2, 'December 2026'));

        $component->call('setFilter', 'earned')
            ->assertSet('loadedPages', 1);

        $htmlReset = $component->html();
        $this->assertSame(15, substr_count($htmlReset, 'data-testid="wallet-row"'));
        $this->assertSame(1, substr_count($htmlReset, 'December 2026'));
    }

    public function test_empty_filter_result_shows_filter_empty_state_not_wallet_empty_state(): void
    {
        [$user] = $this->makeCustomer('UI3-FLT-EMPTY');
        app(WalletService::class)->credit($user, 5000, WalletTransactionSource::Cashback, 'ui3-fe-1', 'Earned only');

        $this->actingAs($user);

        Livewire::test(StorefrontWallet::class)
            ->call('setFilter', 'refunds')
            ->assertSee('data-testid="wallet-filter-empty"', false)
            ->assertSee('No transactions here for this filter.')
            ->assertDontSee('data-testid="wallet-empty"', false);
    }

    public function test_webview_wallet_filters_load_more_and_owner_only_isolation(): void
    {
        app(CashbackSettings::class)->update($this->admin, true, 0);
        [$user, $profile] = $this->makeCustomer('UI3-WV-OWNER');
        [$other] = $this->makeCustomer('UI3-WV-OTHER');

        $address = $this->makeAddress($profile);
        $product = $this->makeProduct();

        for ($i = 1; $i <= 4; $i++) {
            $order = Order::query()->create([
                'order_code' => 'NB-WV-CANC-'.$i,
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

        $wallets = app(WalletService::class);
        $wallets->credit($user, 10100, WalletTransactionSource::Cashback, 'ui3-wv-1', 'Owner earned');
        $wallets->debit($user, 4100, WalletTransactionSource::OrderPayment, 'ui3-wv-2', 'Owner spent');
        $wallets->credit($other, 77700, WalletTransactionSource::AdminAdjustment, 'ui3-wv-other', 'Other secret');

        $ownerToken = app(\App\Services\WhatsAppLinkToken::class)->issue((string) $user->mobile_number);
        $otherToken = app(\App\Services\WhatsAppLinkToken::class)->issue((string) $other->mobile_number);

        // Missing/invalid token is rejected
        $this->get('/m/invalid-token/wallet')->assertNotFound();

        // Owner sees only their own data and URL filters work statelessly
        $ownerAll = $this->get('/m/'.$ownerToken.'/wallet')
            ->assertOk()
            ->assertSee('Paid from wallet')
            ->assertDontSee('₹777')
            ->getContent();
        $this->assertSame(2, substr_count($ownerAll, 'data-testid="wallet-row"'));

        $ownerSpent = $this->get('/m/'.$ownerToken.'/wallet?filter=spent')
            ->assertOk()
            ->assertSee('Paid from wallet')
            ->getContent();
        $this->assertSame(1, substr_count($ownerSpent, 'data-testid="wallet-row"'));

        $ownerInvalid = $this->get('/m/'.$ownerToken.'/wallet?filter=invalid')
            ->assertOk()
            ->getContent();
        $this->assertSame(2, substr_count($ownerInvalid, 'data-testid="wallet-row"'));

        // Other customer cannot see owner's transactions
        $this->get('/m/'.$otherToken.'/wallet')
            ->assertOk()
            ->assertSee('₹777')
            ->assertDontSee('Paid from wallet');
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
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Wallet UI3 Area'], ['is_active' => true]);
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
        $cat = Category::query()->firstOrCreate(['slug' => 'ui3-veg'], ['name' => 'UI3 Veg', 'is_active' => true]);

        return Product::query()->create([
            'name' => 'UI3 Tomato',
            'slug' => 'ui3-tomato-'.uniqid(),
            'sku' => 'SKU-UI3-'.uniqid(),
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
