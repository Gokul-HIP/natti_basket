<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CouponDiscountType;
use App\Enums\OrderPaymentMethod;
use App\Enums\UnitOfMeasure;
use App\Enums\WalletTransactionSource;
use App\Jobs\ProcessWhatsappInboundMessage;
use App\Jobs\SendWhatsappOrderConfirmation;
use App\Models\Area;
use App\Models\Category;
use App\Models\CheckoutPaymentAttempt;
use App\Models\City;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Models\WhatsappInboundMessage;
use App\Services\CartService;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\CustomerPortalService;
use App\Services\ReferralSettings;
use App\Services\WalletCheckoutPolicy;
use App\Services\WalletService;
use App\Services\WebviewCheckoutPaymentService;
use App\Services\WhatsAppLinkToken;
use App\Services\WhatsappInboundMessageService;
use App\Services\WhatsJetClient;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Restored stateless /m/{token} coverage ported from the deleted /w suites.
 */
class WhatsAppStatelessCoverageTest extends TestCase
{
    use RefreshDatabase;

    private string $webhookSecret = 'secret-m1c-webhook';

    private string $phoneNumberId = '1234567890';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Cache::flush();

        config([
            'whatsjet.base_url' => 'https://wa.example.test/api',
            'whatsjet.vendor_uid' => 'vendor-m1c',
            'whatsjet.token' => 'token-m1c',
            'whatsjet.webhook_secret' => $this->webhookSecret,
            'whatsjet.phone_number_id' => $this->phoneNumberId,
            'whatsjet.order_link_rate_limit_minutes' => 2,
            'payment.razorpay.key_id' => 'rzp_test_key',
            'payment.razorpay.key_secret' => 'rzp_test_secret',
            'payment.razorpay.webhook_secret' => 'rzp_test_wh_secret',
            'payment.gateway' => 'sandbox',
        ]);
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function webhookPayload(string $messageId, string $phone, string $body = 'Hi', array $overrides = []): array
    {
        return array_replace_recursive([
            'contact' => [
                'phone_number' => $phone,
                'first_name' => 'Kiran',
            ],
            'message' => [
                'whatsapp_message_id' => $messageId,
                'whatsapp_business_phone_number_id' => $this->phoneNumberId,
                'body' => $body,
                'is_new_message' => true,
            ],
        ], $overrides);
    }

    /**
     * @return array{user: User, address: CustomerAddress, store: LocalStore, product: Product, package: ProductPackage}
     */
    private function seedCheckoutScenario(int $stockQty = 10, int $sellingPricePaise = 120000): array
    {
        $user = app(CustomerPortalService::class)->registerFromWhatsapp('Test Shopper', '+919876543210')->user;
        $city = City::create(['name' => 'Bengaluru', 'slug' => 'blr-'.uniqid(), 'state' => 'Karnataka', 'is_active' => true]);
        $area = Area::create(['city_id' => $city->id, 'name' => 'Indiranagar', 'slug' => 'ind-'.uniqid(), 'is_active' => true]);
        $serviceArea = ServiceArea::create([
            'area_id' => $area->id,
            'pincode' => '56'.random_int(1000, 9999),
            'is_active' => true,
            'is_serviceable' => true,
            'delivery_charge_paise' => 4000,
        ]);
        $store = LocalStore::create([
            'store_code' => 'M1C'.random_int(1000, 9999),
            'name' => 'M1C Hub',
            'contact_person' => 'Lead',
            'mobile_number' => '9876500111',
            'email' => 'm1c@naatibasket.test',
            'address' => 'Hub Rd',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
        ]);
        $address = CustomerAddress::create([
            'customer_profile_id' => $user->customerProfile->id,
            'address_type' => 'home',
            'recipient_name' => 'Test Shopper',
            'recipient_mobile' => '+919876543210',
            'address_line_1' => '1 Test Lane',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'service_area_id' => $serviceArea->id,
            'city' => $city->name,
            'area' => $area->name,
            'pincode' => $serviceArea->pincode,
            'is_default' => true,
            'is_active' => true,
        ]);
        $category = Category::create(['name' => 'Veg '.uniqid(), 'slug' => 'veg-'.uniqid(), 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Fresh Carrot',
            'slug' => 'carrot-'.uniqid(),
            'sku' => 'M1C-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellingPricePaise + 10000,
            'selling_price_paise' => $sellingPricePaise,
            'is_active' => true,
            'short_description' => 'Fresh.',
        ]);
        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellingPricePaise,
            'actual_price_paise' => $sellingPricePaise + 10000,
            'is_default' => true,
            'display_order' => 1,
        ]);
        StoreInventory::create([
            'local_store_id' => $store->id,
            'product_id' => $product->id,
            'quantity_on_hand' => $stockQty.'.000',
            'reserved_quantity' => '0.000',
            'is_active' => true,
        ]);

        return compact('user', 'address', 'store', 'product', 'package');
    }

    // ------------------------------------------------------------------ webhook & inbound

    public function test_wrong_or_unconfigured_webhook_secret_returns_404(): void
    {
        $this->postJson('/webhooks/whatsjet/wrong-secret', $this->webhookPayload('w1', '919800000001'))->assertNotFound();

        config(['whatsjet.webhook_secret' => '']);
        $this->postJson('/webhooks/whatsjet/'.$this->webhookSecret, $this->webhookPayload('w2', '919800000001'))->assertNotFound();
    }

    public function test_status_empty_body_old_and_foreign_number_payloads_are_ignored(): void
    {
        Queue::fake();
        $service = app(WhatsappInboundMessageService::class);

        $this->assertSame(WhatsappInboundMessageService::IGNORED, $service->intake($this->webhookPayload('s1', '919800000001', 'Hi', ['message' => ['status' => 'delivered']])));
        $this->assertSame(WhatsappInboundMessageService::IGNORED, $service->intake($this->webhookPayload('s2', '919800000001', '')));
        $this->assertSame(WhatsappInboundMessageService::IGNORED, $service->intake($this->webhookPayload('s3', '919800000001', 'Hi', ['message' => ['is_new_message' => false]])));
        $this->assertSame(WhatsappInboundMessageService::IGNORED, $service->intake($this->webhookPayload('s4', '919800000001', 'Hi', ['message' => ['whatsapp_business_phone_number_id' => '9999999999']])));

        Queue::assertNothingPushed();
        $this->assertSame(0, WhatsappInboundMessage::query()->count());
    }

    public function test_webhook_stores_message_once_and_dedupes_by_whatsapp_message_id(): void
    {
        Queue::fake();
        $payload = $this->webhookPayload('wamid.dedupe.1', '919800000002', 'Hi');

        $this->postJson('/webhooks/whatsjet/'.$this->webhookSecret, $payload)->assertOk();
        $this->postJson('/webhooks/whatsjet/'.$this->webhookSecret, $payload)->assertOk();

        $this->assertSame(1, WhatsappInboundMessage::query()->count());
        Queue::assertPushed(ProcessWhatsappInboundMessage::class, 1);
    }

    public function test_greeting_creates_passwordless_customer_and_normalizes_phone_formats(): void
    {
        Http::fake(['*' => Http::response(['result' => 'success'], 200)]);
        $service = app(WhatsappInboundMessageService::class);

        $service->intake($this->webhookPayload('wamid.norm.1', '9800000003', 'Hi'));
        $service->intake($this->webhookPayload('wamid.norm.2', '919800000003', 'Hi'));

        $this->assertSame(1, User::query()->whereMobileNumber('919800000003')->count());
        $user = User::query()->whereMobileNumber('919800000003')->sole();
        $this->assertFalse(Hash::check('password', (string) $user->password));
        $this->assertSame(0, DB::table('whatsapp_order_links')->count());
    }

    public function test_non_greeting_message_is_recorded_without_reply_or_customer(): void
    {
        Http::fake();
        app(WhatsappInboundMessageService::class)->intake($this->webhookPayload('wamid.ng.1', '919800000004', 'Where is my order?'));

        $this->assertSame(1, WhatsappInboundMessage::query()->count());
        $this->assertSame(0, User::query()->whereMobileNumber('919800000004')->count());
        Http::assertNothingSent();
    }

    public function test_repeat_greeting_guard_and_staff_rejection(): void
    {
        Http::fake(['*' => Http::response(['result' => 'success'], 200)]);
        $service = app(WhatsappInboundMessageService::class);

        $service->intake($this->webhookPayload('wamid.rg.1', '919800000005', 'Hi'));
        $service->intake($this->webhookPayload('wamid.rg.2', '919800000005', 'Hi'));
        $service->intake($this->webhookPayload('wamid.rg.3', '919800000005', 'Hi'));

        $ctaCount = collect(Http::recorded())->filter(fn ($pair) => isset($pair[0]['cta_url']))->count();
        $textCount = collect(Http::recorded())->filter(fn ($pair) => isset($pair[0]['message_body']))->count();
        $this->assertSame(1, $ctaCount);
        $this->assertSame(1, $textCount);

        $staff = User::factory()->create(['mobile_number' => '+919800000006', 'account_status' => AccountStatus::Active]);
        $staff->assignRole(AdminRole::Admin->value);
        Http::fake(['*' => Http::response(['result' => 'success'], 200)]);
        $service->intake($this->webhookPayload('wamid.staff.1', '919800000006', 'Hi'));
        $service->intake($this->webhookPayload('wamid.staff.2', '919800000006', 'Hi'));
        $this->assertSame(0, DB::table('whatsapp_order_links')->count());
    }

    public function test_whatsjet_client_treats_non_success_and_connection_failure_as_failure(): void
    {
        $client = app(WhatsJetClient::class);

        Http::fake(['*' => Http::response(['result' => 'failed'], 200)]);
        $this->assertFalse($client->sendText('919800000007', 'hello'));

        Http::fake(['*' => Http::failedConnection('Connection refused')]);
        $this->assertFalse($client->sendText('919800000007', 'hello'));
    }

    // ------------------------------------------------------------------ checkout, pricing, stock, coupon, wallet

    public function test_pay_rejects_over_stock_and_exhausted_coupon_before_razorpay(): void
    {
        $s = $this->seedCheckoutScenario(stockQty: 1, sellingPricePaise: 120000);
        app(CartService::class)->add($s['user'], $s['product']->id, $s['package']->id, 1);

        // Drop stock to 0 right before paying.
        StoreInventory::query()->where('product_id', $s['product']->id)->update(['quantity_on_hand' => '0.000']);

        $token = app(WhatsAppLinkToken::class)->issue('+919876543210');
        $this->postJson('/m/'.$token.'/api/checkout/pay', [
            'customer_address_id' => $s['address']->id,
            'scheduled_delivery_date' => now('Asia/Kolkata')->addDay()->toDateString(),
            'delivery_slot' => 'morning',
        ])->assertStatus(422);

        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());

        // Restore stock and test expired coupon rejection before attempt creation.
        StoreInventory::query()->where('product_id', $s['product']->id)->update(['quantity_on_hand' => '10.000']);
        Coupon::create([
            'code' => 'EXPIRED50',
            'title' => 'Expired',
            'discount_type' => CouponDiscountType::Fixed,
            'discount_value_paise' => 5000,
            'application_mode' => 'manual',
            'eligibility_scope' => 'all_products',
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDay(),
            'is_active' => true,
        ]);

        $this->postJson('/m/'.$token.'/api/checkout/pay', [
            'customer_address_id' => $s['address']->id,
            'scheduled_delivery_date' => now('Asia/Kolkata')->addDay()->toDateString(),
            'delivery_slot' => 'morning',
            'coupon_code' => 'EXPIRED50',
        ])->assertStatus(422);

        $this->assertSame(0, CheckoutPaymentAttempt::query()->count());
    }

    public function test_amount_mismatch_is_rejected_and_creates_no_order(): void
    {
        $s = $this->seedCheckoutScenario();
        app(CartService::class)->add($s['user'], $s['product']->id, $s['package']->id, 1);

        $started = app(WebviewCheckoutPaymentService::class)->start($s['user'], [
            'customer_address_id' => $s['address']->id,
            'scheduled_delivery_date' => now('Asia/Kolkata')->addDay()->toDateString(),
            'delivery_slot' => 'morning',
        ]);
        $attempt = $started['attempt'];

        $result = app(CheckoutPaymentAttemptService::class)->acceptVerifiedCapture(
            $s['user'],
            $attempt,
            'pay_mismatch_1',
            ((int) $attempt->amount_paise) - 500,
            'INR',
            ['amount' => ((int) $attempt->amount_paise) - 500],
            'webhook',
        );

        $this->assertNotSame('confirmed', $result['outcome']);
        $this->assertNull($result['order']);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_finalize_clears_paid_cart_lines_and_queues_confirmation_once(): void
    {
        Queue::fake();
        $s = $this->seedCheckoutScenario();
        app(CartService::class)->add($s['user'], $s['product']->id, $s['package']->id, 1);

        $started = app(WebviewCheckoutPaymentService::class)->start($s['user'], [
            'customer_address_id' => $s['address']->id,
            'scheduled_delivery_date' => now('Asia/Kolkata')->addDay()->toDateString(),
            'delivery_slot' => 'morning',
        ]);
        $attempt = $started['attempt'];

        $first = app(CheckoutPaymentAttemptService::class)->acceptVerifiedCapture(
            $s['user'], $attempt, 'pay_ok_1', (int) $attempt->amount_paise, 'INR', ['status' => 'captured', 'method' => 'upi'], 'callback',
        );
        $second = app(CheckoutPaymentAttemptService::class)->acceptVerifiedCapture(
            $s['user'], $attempt->fresh(), 'pay_ok_1', (int) $attempt->amount_paise, 'INR', ['status' => 'captured', 'method' => 'upi'], 'webhook',
        );

        $this->assertSame($first['order']->id, $second['order']->id);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(0, app(CartService::class)->totalQuantityForUser($s['user']));
        Queue::assertPushed(SendWhatsappOrderConfirmation::class, fn ($job): bool => $job->orderId === $first['order']->id);
    }

    public function test_wallet_cap_is_enforced_at_checkout(): void
    {
        $s = $this->seedCheckoutScenario(stockQty: 5, sellingPricePaise: 150000);
        app(WalletService::class)->credit($s['user'], 500000, WalletTransactionSource::AdminAdjustment, 'cap-test', 'Top up');
        \App\Models\SystemSetting::query()->updateOrCreate(
            ['key' => 'minimum_order_value_paise'],
            ['value' => '100000'],
        );

        $summary = app(WalletCheckoutPolicy::class)->summaryFor($s['user'], true, 150000);
        $this->assertSame(500000, $summary['balance_paise']);
        $this->assertLessThanOrEqual(50000, $summary['usable_paise']);
    }

    // ------------------------------------------------------------------ asset URL integrity

    public function test_every_m_page_renders_valid_root_or_https_asset_urls_pointing_to_public_files(): void
    {
        TrustProxies::at('*');
        $s = $this->seedCheckoutScenario();
        app(CartService::class)->add($s['user'], $s['product']->id, $s['package']->id, 1);
        app(ReferralSettings::class)->update(
            User::factory()->create()->assignRole(AdminRole::SuperAdmin->value),
            [
                'enabled' => true,
                'referrer_reward_paise' => 5000,
                'referred_reward_paise' => 2000,
                'min_first_order_paise' => 0,
                'max_rewards_per_referrer' => 0,
                'share_message' => '',
            ],
        );

        $token = app(WhatsAppLinkToken::class)->issue('+919876543210');

        foreach (['', '/cart', '/address', '/checkout', '/wallet', '/refer'] as $suffix) {
            $html = $this->get('http://tunnel.example.com/m/'.$token.$suffix, [
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Host' => 'tunnel.example.com',
                'X-Forwarded-Port' => '443',
            ])->assertOk()->getContent();

            $this->assertStringNotContainsString('h-[46px]', $html, 'Tailwind logo class must not appear on plain-CSS /m pages.');
            $this->assertStringContainsString('class="logo__img"', $html);

            preg_match_all('/<(?:link|script|img)\b[^>]*\b(?:href|src)="([^"]+)"/i', $html, $matches);
            foreach ($matches[1] as $url) {
                $this->assertTrue(
                    str_starts_with($url, '/') || str_starts_with($url, 'https://'),
                    "Non-root/non-https asset URL found on /m/{token}{$suffix}: {$url}",
                );

                if (str_starts_with($url, 'https://tunnel.example.com/')) {
                    $path = parse_url($url, PHP_URL_PATH) ?: '';
                    if ($path !== '' && ! str_starts_with($path, '/storefront/catalogue-media/') && ! str_starts_with($path, '/livewire-')) {
                        $this->assertFileExists(public_path(ltrim($path, '/')), "Missing public asset {$path} on /m/{token}{$suffix}");
                    }
                }
            }
        }
    }

    public function test_cart_api_returns_full_summary_fields_and_correct_totals(): void
    {
        $s = $this->seedCheckoutScenario(stockQty: 10, sellingPricePaise: 60000);
        $token = app(WhatsAppLinkToken::class)->issue('+919876543210');

        $added = $this->postJson('/m/'.$token.'/api/cart/items', [
            'product_id' => $s['product']->id,
            'product_package_id' => $s['package']->id,
            'quantity' => 1,
        ])->assertOk()->json();

        foreach ([
            'cart_count', 'has_lines', 'merchandise_subtotal_paise', 'deal_discount_paise',
            'coupon_discount_paise', 'delivery_paise', 'delivery_label', 'grand_total_paise',
            'grand_total_formatted', 'minimum_order_value_paise', 'below_minimum',
            'remaining_to_minimum_paise', 'hint', 'checkout_enabled', 'lines', 'basket_lines',
        ] as $field) {
            $this->assertArrayHasKey($field, $added, "Missing summary field: {$field}");
        }

        $this->assertSame(1, $added['cart_count']);
        $this->assertSame(60000, $added['merchandise_subtotal_paise']);
        $this->assertCount(1, $added['lines']);

        $lineId = $added['lines'][0]['id'];
        $updated = $this->patchJson('/m/'.$token.'/api/cart/items/'.$lineId, ['quantity' => 2])
            ->assertOk()
            ->json();
        $this->assertSame(2, $updated['cart_count']);
        $this->assertSame(120000, $updated['merchandise_subtotal_paise']);

        $removed = $this->deleteJson('/m/'.$token.'/api/cart/items/'.$lineId)
            ->assertOk()
            ->json();
        $this->assertSame(0, $removed['cart_count']);
        $this->assertFalse($removed['has_lines']);
        $this->assertFalse($removed['checkout_enabled']);
    }

    public function test_each_m_page_includes_expected_stylesheets_and_m_app_js_has_no_location_reload(): void
    {
        $s = $this->seedCheckoutScenario();
        app(CartService::class)->add($s['user'], $s['product']->id, $s['package']->id, 1);
        app(ReferralSettings::class)->update(
            User::factory()->create()->assignRole(AdminRole::SuperAdmin->value),
            [
                'enabled' => true, 'referrer_reward_paise' => 5000, 'referred_reward_paise' => 2000,
                'min_first_order_paise' => 0, 'max_rewards_per_referrer' => 0, 'share_message' => '',
            ],
        );
        $token = app(WhatsAppLinkToken::class)->issue('+919876543210');

        $expectedSheets = [
            '' => ['tokens', 'base', 'layout', 'components', 'shop-pages', 'webview'],
            '/cart' => ['tokens', 'base', 'layout', 'components', 'pages', 'shop-pages', 'webview'],
            '/address' => ['tokens', 'base', 'layout', 'components', 'pages', 'checkout-pages', 'webview'],
            '/checkout' => ['tokens', 'base', 'layout', 'components', 'pages', 'checkout-pages', 'webview'],
            '/wallet' => ['tokens', 'base', 'layout', 'components', 'pages', 'account-hub', 'wallet', 'webview'],
            '/refer' => ['tokens', 'base', 'layout', 'components', 'pages', 'account-hub', 'referral', 'webview'],
        ];

        foreach ($expectedSheets as $suffix => $sheets) {
            $html = $this->get('/m/'.$token.$suffix)->assertOk()->getContent();
            foreach ($sheets as $sheet) {
                $this->assertStringContainsString('/webview/css/'.$sheet.'.css', $html, "Missing {$sheet}.css on /m/{token}{$suffix}");
            }
        }

        $js = (string) file_get_contents(public_path('webview/js/m-app.js'));
        $this->assertStringNotContainsString('location.reload', $js);
    }

    public function test_m1e_hidden_override_single_cta_search_checkout_summary_and_wallet_fragment(): void
    {
        $css = (string) file_get_contents(public_path('webview/css/webview.css'));
        $this->assertStringContainsString('[hidden]', $css);
        $this->assertStringContainsString('display: none !important;', $css);

        $s = $this->seedCheckoutScenario(stockQty: 5, sellingPricePaise: 150000);
        app(CartService::class)->add($s['user'], $s['product']->id, $s['package']->id, 1);
        app(WalletService::class)->credit($s['user'], 500000, WalletTransactionSource::AdminAdjustment, 'm1e-cap', 'Top up');
        $token = app(WhatsAppLinkToken::class)->issue('+919876543210');

        // Shop: no search form action / name="q", exactly one visible Proceed button (bar-disabled is hidden)
        $shop = $this->get('/m/'.$token)->assertOk()->getContent();
        $this->assertStringNotContainsString('name="q"', $shop);
        $this->assertStringNotContainsString('<form class="search"', $shop);
        $this->assertMatchesRegularExpression('/data-m-bar-disabled[^>]*hidden/', $shop);
        $this->assertDoesNotMatchRegularExpression('/data-m-bar-link[^>]*hidden/', $shop);

        // Cart: exactly one visible Proceed button
        $cart = $this->get('/m/'.$token.'/cart')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-m-proceed-disabled[^>]*hidden/', $cart);
        $this->assertDoesNotMatchRegularExpression('/data-m-proceed-link[^>]*hidden/', $cart);

        // Checkout: date chips, slot chips, coupon box, wallet switch
        $checkout = $this->get('/m/'.$token.'/checkout')->assertOk()->getContent();
        $this->assertStringContainsString('class="date-btn', $checkout);
        $this->assertStringContainsString('class="slot-btn', $checkout);
        $this->assertStringContainsString('class="coupon-box"', $checkout);
        $this->assertStringContainsString('class="wallet-switch"', $checkout);

        // Checkout summary JSON API
        $summary = $this->postJson('/m/'.$token.'/api/checkout/summary', [
            'customer_address_id' => $s['address']->id,
            'use_wallet' => true,
        ])->assertOk()->json();
        $this->assertTrue($summary['ok']);
        $this->assertArrayHasKey('subtotal_formatted', $summary);
        $this->assertArrayHasKey('payable_formatted', $summary);
        $this->assertArrayHasKey('pay_enabled', $summary);
        $this->assertArrayHasKey('wallet_cap_label', $summary);

        // Wallet fragment JSON API
        $frag = $this->getJson('/m/'.$token.'/api/wallet/fragment?filter=all&page=1')
            ->assertOk()
            ->json();
        $this->assertTrue($frag['ok']);
        $this->assertSame('all', $frag['filter']);
        $this->assertStringContainsString('wallet-ledger', $frag['html']);
    }

    public function test_m1f_class_parity_on_address_cart_checkout_and_shop(): void
    {
        $s = $this->seedCheckoutScenario(stockQty: 5, sellingPricePaise: 150000);
        app(CartService::class)->add($s['user'], $s['product']->id, $s['package']->id, 1);
        $token = app(WhatsAppLinkToken::class)->issue('+919876543210');

        // Shop: original card and sticky bar classes
        $shop = $this->get('/m/'.$token)->assertOk()->getContent();
        foreach (['home-main', 'product-grid', 'product-card', 'product-card__row', 'cart-bar', 'cart-bar__inner', 'cart-bar__cta'] as $cls) {
            $this->assertStringContainsString($cls, $shop, "Missing shop class: {$cls}");
        }

        // Cart: original summary-total, btn-block, continue-link, summary-trust
        $cart = $this->get('/m/'.$token.'/cart')->assertOk()->getContent();
        foreach (['cart-line', 'inline-stepper', 'summary-card', 'summary-total', 'btn-block', 'continue-link', 'summary-trust'] as $cls) {
            $this->assertStringContainsString($cls, $cart, "Missing cart class: {$cls}");
        }

        // Checkout: original checkout-layout, totals, totals__grand, place-btn, pay-soon-note, .sheet-option, .radio-dot
        $checkout = $this->get('/m/'.$token.'/checkout')->assertOk()->getContent();
        foreach (['checkout-layout', 'step-head', 'step-num', 'sheet-option', 'radio-dot', 'date-grid', 'slot-grid', 'totals', 'totals__grand', 'place-btn', 'pay-soon-note', 'continue-link'] as $cls) {
            $this->assertStringContainsString($cls, $checkout, "Missing checkout class: {$cls}");
        }

        // Address: always two-column address-layout, field + control wrapper, check-row, default-card, other-addresses
        $address = $this->get('/m/'.$token.'/address')->assertOk()->getContent();
        foreach (['address-layout', 'default-card', 'other-addresses', 'address-form', 'field-grid', 'control', 'control__prefix', 'check-row', 'form-actions'] as $cls) {
            $this->assertStringContainsString($cls, $address, "Missing address class: {$cls}");
        }
    }

    public function test_m1g_checkout_compact_card_bsheet_and_address_spacing(): void
    {
        $s = $this->seedCheckoutScenario(stockQty: 5, sellingPricePaise: 150000);
        app(CartService::class)->add($s['user'], $s['product']->id, $s['package']->id, 1);
        $token = app(WhatsAppLinkToken::class)->issue('+919876543210');

        $checkout = $this->get('/m/'.$token.'/checkout')->assertOk()->getContent();
        // Compact single selected card + Change button + .bsheet slide-up modal
        $this->assertStringContainsString('data-m-selected-card', $checkout);
        $this->assertStringContainsString('data-m-open-sheet', $checkout);
        $this->assertStringContainsString('id="address-sheet"', $checkout);
        $this->assertStringContainsString('class="bsheet"', $checkout);
        $this->assertStringContainsString('class="bsheet__backdrop"', $checkout);
        $this->assertStringContainsString('class="bsheet__grab"', $checkout);
        $this->assertStringContainsString('data-m-pick-address', $checkout);
        $this->assertStringContainsString('data-m-selected-address-input', $checkout);
        $this->assertStringContainsString('class="sheet-option', $checkout);
        $this->assertStringContainsString('class="radio-dot"', $checkout);
        $this->assertStringNotContainsString('checkout-addr-card', $checkout);

        $js = (string) file_get_contents(public_path('webview/js/m-app.js'));
        $this->assertStringContainsString('data-m-pick-address', $js);
        $this->assertStringContainsString('refreshCheckoutSummary()', $js);
        $this->assertStringContainsString('closeAddressSheet()', $js);
        $this->assertStringContainsString('is-closing', $js);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $js);

        $css = (string) file_get_contents(public_path('webview/css/webview.css'));
        $this->assertStringContainsString('.page-checkout .place-btn', $css);
        $this->assertStringContainsString('.page-address .check-row', $css);
        $this->assertStringContainsString('margin-bottom: 14px;', $css);
    }

    public function test_m1i_wallet_fragment_matches_full_page_markup_and_checkout_overflow_fixes(): void
    {
        $s = $this->seedCheckoutScenario(stockQty: 5, sellingPricePaise: 150000);
        app(CartService::class)->add($s['user'], $s['product']->id, $s['package']->id, 1);
        app(WalletService::class)->credit($s['user'], 50000, WalletTransactionSource::AdminAdjustment, 'm1i-tx-1', 'Credit note');
        $token = app(WhatsAppLinkToken::class)->issue('+919876543210');

        // Both the full wallet page and the fragment API must render identical row markup (including leading icon).
        $fullPage = $this->get('/m/'.$token.'/wallet')->assertOk()->getContent();
        $frag = $this->getJson('/m/'.$token.'/api/wallet/fragment?filter=all&page=1')->assertOk()->json();
        $fragHtml = (string) ($frag['html'] ?? '');

        foreach (['wallet-months', 'wallet-ledger', 'wallet-ledger__row', 'wallet-ledger__icon', 'wallet-ledger__body', 'wallet-ledger__title', 'wallet-ledger__amounts', 'wallet-ledger__balance'] as $cls) {
            $this->assertStringContainsString($cls, $fullPage, "Missing on full wallet page: {$cls}");
            $this->assertStringContainsString($cls, $fragHtml, "Missing in wallet fragment: {$cls}");
        }

        // Checkout: coupon flex row + textarea rows/placeholder
        $checkout = $this->get('/m/'.$token.'/checkout')->assertOk()->getContent();
        $this->assertStringContainsString('class="coupon-input-row"', $checkout);
        $this->assertStringContainsString('rows="3"', $checkout);
        $this->assertStringContainsString('e.g. Leave with the security guard', $checkout);

        $css = (string) file_get_contents(public_path('webview/css/webview.css'));
        $this->assertStringContainsString('.coupon-input-row .control', $css);
        $this->assertStringContainsString('min-height: 96px;', $css);
        $this->assertStringContainsString('.plain-card textarea', $css);
    }

    public function test_m1j_search_selects_weekly_baskets_and_fly_to_basket(): void
    {
        $s = $this->seedCheckoutScenario(stockQty: 5, sellingPricePaise: 150000);
        $token = app(WhatsAppLinkToken::class)->issue('+919876543210');

        // 1) /m search uses type="text" inputmode="search" with single custom clear button
        $shop = $this->get('/m/'.$token)->assertOk()->getContent();
        $this->assertStringNotContainsString('type="search"', $shop);
        $this->assertStringContainsString('inputmode="search"', $shop);
        $this->assertStringContainsString('data-m-search-clear', $shop);
        // No weekly baskets seeded => Weekly Baskets section hidden on /m shop
        $this->assertStringNotContainsString('data-testid="weekly-baskets"', $shop);
        $this->assertStringNotContainsString('Weekly Baskets', $shop);

        // 2) Styled dropdown script loaded & address select ids/names/options preserved
        $address = $this->get('/m/'.$token.'/address')->assertOk()->getContent();
        $this->assertStringContainsString('/webview/js/m-select.js', $address);
        foreach (['id="m-address-type"', 'name="address_type"', 'id="m-city-id"', 'name="city_id"', 'id="m-area-id"', 'name="area_id"', 'id="m-service-area-id"', 'name="service_area_id"'] as $attr) {
            $this->assertStringContainsString($attr, $address, "Missing select attr: {$attr}");
        }
        $mSelectJs = (string) file_get_contents(public_path('webview/js/m-select.js'));
        $this->assertStringContainsString('aria-haspopup', $mSelectJs);
        $this->assertStringContainsString('role', $mSelectJs);
        $this->assertStringContainsString('mSelectRefresh', $mSelectJs);

        // 3) Storefront home hides #baskets section and hero anchor & renumbers promise eyebrow to 04 when empty
        $homeEmpty = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="baskets"', $homeEmpty);
        $this->assertStringNotContainsString('href="#baskets"', $homeEmpty);
        $this->assertStringNotContainsString('Weekly Vegetable Baskets', $homeEmpty);
        $this->assertStringContainsString('04 / Our promise', $homeEmpty);

        // 4) When an active weekly basket exists, both storefront home and /m shop render it (and home keeps 05 / Our promise)
        $basket = \App\Models\WeeklyBasket::query()->create([
            'name' => 'M1j Family Basket',
            'description' => 'Fresh weekly pack.',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(7),
            'is_active' => true,
            'display_order' => 1,
            'calculated_mrp_paise' => 30000,
            'calculated_selling_paise' => 25000,
            'mrp_paise' => 30000,
            'selling_price_paise' => 25000,
            'prices_manual' => false,
        ]);
        \App\Models\WeeklyBasketItem::query()->create([
            'weekly_basket_id' => $basket->id,
            'product_id' => $s['product']->id,
            'product_package_id' => $s['package']->id,
            'quantity' => 1,
            'display_order' => 1,
        ]);

        $homeWith = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('id="baskets"', $homeWith);
        $this->assertStringContainsString('href="#baskets"', $homeWith);
        $this->assertStringContainsString('Weekly Vegetable Baskets', $homeWith);
        $this->assertStringContainsString('05 / Our promise', $homeWith);

        $shopWith = $this->get('/m/'.$token)->assertOk()->getContent();
        $this->assertStringContainsString('data-testid="weekly-baskets"', $shopWith);
        $this->assertStringContainsString('M1j Family Basket', $shopWith);

        // 5) Fly-to-basket helper & reduced-motion support present
        $mAppJs = (string) file_get_contents(public_path('webview/js/m-app.js'));
        $this->assertStringContainsString('function flyToBasket', $mAppJs);
        $this->assertStringContainsString('activeFlyClones >= 3', $mAppJs);
        $css = (string) file_get_contents(public_path('webview/css/webview.css'));
        $this->assertStringContainsString('.m-fly-clone', $css);
        $this->assertStringContainsString('.m-badge-bump', $css);
        $this->assertStringContainsString('::-webkit-search-cancel-button', $css);
    }

    public function test_m1k_scroll_fx_hooks_css_and_script(): void
    {
        $this->seedCheckoutScenario(stockQty: 5, sellingPricePaise: 150000);
        $token = app(WhatsAppLinkToken::class)->issue('+919876543210');

        // 1) /m layout loads m-scroll-fx.js with defer; shop has data-m-parallax hook
        $shop = $this->get('/m/'.$token)->assertOk()->getContent();
        $this->assertStringContainsString('/webview/js/m-scroll-fx.js', $shop);
        $this->assertMatchesRegularExpression('/m-scroll-fx\.js[^>]*defer/', $shop);
        $this->assertStringContainsString('data-m-parallax', $shop);

        // 2) SF4: webview.css keeps image-only parallax tunable and reduced-motion override, removes .m-reveal hidden state
        $css = (string) file_get_contents(public_path('webview/css/webview.css'));
        foreach (['--fx-image-scale: 1.12;', '--fx-image-shift: 6;', 'translate3d(0, calc(var(--m-py, 0) * 1%), 0) scale(var(--fx-image-scale, 1.12))'] as $tokenStr) {
            $this->assertStringContainsString($tokenStr, $css, "Missing CSS token/rule: {$tokenStr}");
        }
        $this->assertStringNotContainsString('.m-fx .m-reveal:not(.is-in)', $css);
        $this->assertMatchesRegularExpression('/@media\s*\(prefers-reduced-motion:\s*reduce\)\s*\{[^}]*\[data-m-parallax\]/s', $css);

        // 3) m-scroll-fx.js uses IntersectionObserver, requestAnimationFrame, passive listeners, and no setInterval
        $js = (string) file_get_contents(public_path('webview/js/m-scroll-fx.js'));
        $this->assertStringContainsString('IntersectionObserver', $js);
        $this->assertStringContainsString('requestAnimationFrame', $js);
        $this->assertStringContainsString('mScrollFxRefresh', $js);
        $this->assertStringNotContainsString('setInterval', $js);
        $this->assertMatchesRegularExpression("/addEventListener\('scroll',\s*scheduleParallax,\s*\{\s*passive:\s*true\s*\}\)/", $js);
        $this->assertMatchesRegularExpression("/addEventListener\('resize',[\s\S]*?\{\s*passive:\s*true\s*\}\)/", $js);
    }
}
