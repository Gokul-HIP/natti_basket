<?php

namespace Tests\Feature;

use App\Enums\AddressType;
use App\Enums\DeliverySlot;
use App\Enums\RegistrationSource;
use App\Enums\UnitOfMeasure;
use App\Livewire\Webview\Address as WebviewAddress;
use App\Livewire\Webview\Cart as WebviewCart;
use App\Livewire\Webview\Checkout as WebviewCheckout;
use App\Livewire\Webview\Shop as WebviewShop;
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
use App\Models\WhatsappOrderLink;
use App\Services\CartService;
use App\Services\CustomerPortalService;
use App\Services\SystemSettingService;
use App\Services\WhatsappOrderLinkService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappWebviewStageW2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_all_webview_pages_render_for_redeemed_link_and_show_friendly_page_otherwise(): void
    {
        $routes = [
            '/w',
            '/w/cart',
            '/w/address',
            '/w/checkout',
            '/w/order-confirmation/wa-ref-9f8a7b',
        ];

        foreach ($routes as $uri) {
            $this->get($uri)
                ->assertStatus(401)
                ->assertSee('Open your order link');
        }

        $profile = app(CustomerPortalService::class)->registerFromWhatsapp('Lakshmi WA', '+919876543210');
        $issued = app(WhatsappOrderLinkService::class)->issue($profile, '919876543210');
        $this->assertNotNull($issued);

        $this->get('/w/'.$issued['token'])->assertRedirect(route('whatsapp.webview.home'));
        $this->assertAuthenticatedAs($profile->user, 'webview');
        $this->assertGuest('web');

        $this->get('/w')->assertOk()->assertSee('Proceed to Checkout');
        $this->get('/w/cart')->assertOk()->assertSee('My Basket');
        $this->get('/w/address')->assertOk()->assertSee('Delivery Address');
        $this->get('/w/checkout')->assertOk()->assertSee('Complete Your Basket');
        // Unknown references (and anything not owned by this customer) are a plain 404.
        $this->get('/w/order-confirmation/wa-ref-9f8a7b')->assertNotFound();

        // Numeric order IDs in URLs are never accepted.
        $this->get('/w/order-confirmation/12345')->assertNotFound();

        // Expired bound link transitions active session to 410 friendly page.
        WhatsappOrderLink::sole()->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->get('/w/cart')
            ->assertStatus(410)
            ->assertSee('This link has expired');
        $this->assertGuest('webview');
    }

    public function test_forwarded_link_or_mismatched_binding_blocks_webview_pages_and_main_site_stays_unreachable(): void
    {
        $profile = app(CustomerPortalService::class)->registerFromWhatsapp('Ravi Kumar', '+919876543211');
        $issued = app(WhatsappOrderLinkService::class)->issue($profile, '919876543211');
        $this->assertNotNull($issued);

        $this->get('/w/'.$issued['token'])->assertRedirect(route('whatsapp.webview.home'));

        // Main-site customer & admin routes cannot be accessed with a webview session.
        $this->get(route('storefront.profile'))->assertRedirect(route('login'));
        $this->get(route('storefront.support.index'))->assertRedirect(route('login'));
        $this->get('/admin')->assertRedirect(route('login'));
        $this->assertGuest('web');

        // Another browser session trying to reuse the bound link gets 403 friendly page.
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->get('/w/'.$issued['token'])
            ->assertForbidden()
            ->assertSee('This link is already in use');

        // Even if a session tampered with its binding secret, EnsureWebviewSession rejects it.
        $link = WhatsappOrderLink::sole();
        $this->actingAs($profile->user, 'webview')
            ->withSession([
                WhatsappOrderLinkService::SESSION_LINK_KEY => $link->id,
                WhatsappOrderLinkService::SESSION_BINDING_KEY => 'wrong-secret',
            ])
            ->get('/w/checkout')
            ->assertForbidden()
            ->assertSee('This link is already in use');
    }

    public function test_shop_follows_storefront_visibility_stock_and_package_pricing_rules(): void
    {
        $profile = app(CustomerPortalService::class)->registerFromWhatsapp('Meera', '+919876543212');

        $activeCat = Category::create([
            'name' => 'Gourds & Beans',
            'slug' => 'gourds-beans',
            'is_active' => true,
            'display_order' => 1,
        ]);
        $inactiveCat = Category::create([
            'name' => 'Hidden Category',
            'slug' => 'hidden-category',
            'is_active' => false,
            'display_order' => 2,
        ]);

        [$visibleProduct, $pack500g] = $this->makeProduct($activeCat, 'Naati Ridge Gourd', 'naati-ridge-gourd', 4500, '0.500');
        $pack1kg = ProductPackage::create([
            'product_id' => $visibleProduct->id,
            'quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 8500,
            'actual_price_paise' => 9500,
            'is_default' => false,
            'display_order' => 2,
        ]);
        $this->stockProduct($visibleProduct, '2.000');

        [$inactiveProduct] = $this->makeProduct($activeCat, 'Draft Spinach', 'draft-spinach', 3000, '1.000', isActive: false);
        $this->stockProduct($inactiveProduct, '10.000');

        [$hiddenCatProduct] = $this->makeProduct($inactiveCat, 'Secret Yam', 'secret-yam', 6000, '1.000', isActive: true);
        $this->stockProduct($hiddenCatProduct, '10.000');

        [$outOfStockProduct, $oosPack] = $this->makeProduct($activeCat, 'Sold Out Carrot', 'sold-out-carrot', 5000, '1.000');
        $this->stockProduct($outOfStockProduct, '0.000');

        $response = $this->actingAs($profile->user, 'webview')->get('/w');
        $response->assertOk()
            ->assertSee('Naati Ridge Gourd')
            ->assertSee('₹45')
            ->assertSee('Sold Out Carrot')
            ->assertSee('Out of Stock')
            ->assertDontSee('Draft Spinach')
            ->assertDontSee('Secret Yam')
            ->assertDontSee('Farm-Direct Discount');

        // Selecting 1 kg package updates price on card and adds to server cart; stock cap is enforced.
        Livewire::actingAs($profile->user, 'webview')
            ->test(WebviewShop::class)
            ->call('selectPack', $visibleProduct->id, $pack1kg->id)
            ->assertSee('₹85')
            ->call('increasePackage', $visibleProduct->id, $pack1kg->id)
            ->call('increasePackage', $visibleProduct->id, $pack1kg->id)
            ->call('increasePackage', $visibleProduct->id, $pack1kg->id); // capped at 2 units (2.000 kg / 1.000 kg)

        $this->assertSame(2, app(CartService::class)->totalQuantityForUser($profile->user));

        // Out-of-stock package cannot be added.
        Livewire::actingAs($profile->user, 'webview')
            ->test(WebviewShop::class)
            ->call('increasePackage', $outOfStockProduct->id, $oosPack->id);

        $this->assertSame(2, app(CartService::class)->totalQuantityForUser($profile->user));
    }

    public function test_minimum_order_uses_system_setting_and_shop_bar_matches_checkout_grand_total(): void
    {
        $profile = app(CustomerPortalService::class)->registerFromWhatsapp('Ananya', '+919876543213');
        $serviceArea = $this->makeServiceArea(3500);
        $this->makeAddress($profile, $serviceArea);

        $category = Category::create(['name' => 'Roots', 'slug' => 'roots', 'is_active' => true]);
        [$potato, $potatoPack] = $this->makeProduct($category, 'Ooty Potato', 'ooty-potato', 12000, '1.000');
        $this->stockProduct($potato, '20.000');

        // Default system setting is 100000 paise (₹1,000), never prototype's ₹200.
        $this->assertSame(100000, app(SystemSettingService::class)->minimumOrderValuePaise());

        $this->actingAs($profile->user, 'webview')
            ->get('/w')
            ->assertOk()
            ->assertSee('Minimum order ₹1,000')
            ->assertDontSee('Minimum order ₹200');

        // Update app's minimum order setting to 30000 paise (₹300).
        SystemSetting::query()->updateOrCreate(
            ['key' => SystemSettingService::KEY_MINIMUM_ORDER_VALUE_PAISE],
            ['value' => '30000'],
        );

        // Add 2 × ₹120 = ₹240 (below ₹300 minimum; delivery is ₹35 -> Grand Total ₹275).
        app(CartService::class)->add($profile->user, $potato->id, $potatoPack->id, 2);

        $this->actingAs($profile->user, 'webview')
            ->get('/w')
            ->assertOk()
            ->assertSee('₹275')
            ->assertSee('Add ₹60 more (min ₹300)');

        $this->actingAs($profile->user, 'webview')
            ->get('/w/cart')
            ->assertOk()
            ->assertSee('Minimum Order: ₹300')
            ->assertSee('Add ₹60 more')
            ->assertSee('₹275');

        $this->actingAs($profile->user, 'webview')
            ->get('/w/checkout')
            ->assertOk()
            ->assertSee('Minimum order value is ₹300')
            ->assertSee('₹275')
            ->assertSee('data-testid="checkout-pay-btn"', false)
            ->assertSee('disabled', false);

        // Add 1 more unit -> 3 × ₹120 = ₹360 (>= ₹300 minimum) + ₹35 delivery = ₹395 on all 3 screens.
        app(CartService::class)->add($profile->user, $potato->id, $potatoPack->id, 1);

        $this->actingAs($profile->user, 'webview')
            ->get('/w')
            ->assertOk()
            ->assertSee('₹395')
            ->assertSee('3 items in basket');

        $this->actingAs($profile->user, 'webview')
            ->get('/w/checkout')
            ->assertOk()
            ->assertSee('₹395')
            ->assertDontSee('Minimum order value is ₹300');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_cart_and_address_ownership_isolates_customers(): void
    {
        $profileA = app(CustomerPortalService::class)->registerFromWhatsapp('Customer A', '+919876543221');
        $profileB = app(CustomerPortalService::class)->registerFromWhatsapp('Customer B', '+919876543222');

        $serviceArea = $this->makeServiceArea(0);
        $addressA = $this->makeAddress($profileA, $serviceArea, 'Secret Villa A');

        $category = Category::create(['name' => 'Leafy', 'slug' => 'leafy', 'is_active' => true]);
        [$palak, $palakPack] = $this->makeProduct($category, 'Organic Palak', 'organic-palak', 4000, '1.000');
        $this->stockProduct($palak, '20.000');

        $cartItemA = app(CartService::class)->add($profileA->user, $palak->id, $palakPack->id, 2);

        // Customer B sees empty cart and cannot mutate Customer A's cart line.
        $this->actingAs($profileB->user, 'webview')
            ->get('/w/cart')
            ->assertOk()
            ->assertSee('Your basket is empty')
            ->assertDontSee('Organic Palak');

        Livewire::actingAs($profileB->user, 'webview')
            ->test(WebviewCart::class)
            ->call('remove', $cartItemA->id)
            ->call('increase', $cartItemA->id);

        $this->assertSame(2, app(CartService::class)->totalQuantityForUser($profileA->user));

        // Customer B sees empty address book and cannot edit, delete, or select Customer A's address.
        $this->actingAs($profileB->user, 'webview')
            ->get('/w/address')
            ->assertOk()
            ->assertSee('No saved addresses yet')
            ->assertDontSee('Secret Villa A');

        Livewire::actingAs($profileB->user, 'webview')
            ->test(WebviewAddress::class)
            ->call('startEdit', $addressA->id)
            ->assertHasErrors('recipient_name')
            ->call('setDefault', $addressA->id)
            ->assertHasErrors('recipient_name');

        Livewire::actingAs($profileB->user, 'webview')
            ->test(WebviewCheckout::class)
            ->call('selectAddress', $addressA->id)
            ->assertHasErrors('customerAddressId');

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $addressA->id,
            'customer_profile_id' => $profileA->id,
            'address_line_1' => 'Secret Villa A',
        ]);
    }

    public function test_address_validation_service_area_check_and_saving_corrected_whatsapp_name(): void
    {
        $firstCustomer = app(CustomerPortalService::class)->registerFromWhatsapp('WhatsApp Customer', '+919876543231');
        $secondCustomer = app(CustomerPortalService::class)->registerFromWhatsapp('9876543232', '+919876543232');

        $this->assertSame(RegistrationSource::Whatsapp, $firstCustomer->registration_source);
        $this->assertNull($firstCustomer->user->email);
        $this->assertNull($secondCustomer->user->email);

        $serviceArea = $this->makeServiceArea(2000);
        $inactiveServiceArea = ServiceArea::create([
            'area_id' => $serviceArea->area_id,
            'pincode' => '560099',
            'delivery_charge_paise' => 2000,
            'is_active' => false,
        ]);

        // Validation rejects invalid phone and non-serviceable PIN.
        Livewire::actingAs($firstCustomer->user, 'webview')
            ->test(WebviewAddress::class)
            ->assertSet('recipient_name', 'WhatsApp Customer')
            ->assertSet('recipient_mobile', '9876543231')
            ->assertSet('save_customer_name', true)
            ->set('recipient_name', '')
            ->set('recipient_mobile', '123')
            ->set('address_line_1', '')
            ->call('save')
            ->assertHasErrors(['recipient_name', 'recipient_mobile', 'address_line_1', 'city_id', 'area_id', 'service_area_id']);

        Livewire::actingAs($firstCustomer->user, 'webview')
            ->test(WebviewAddress::class)
            ->set('recipient_name', 'Kavitha Murthy')
            ->set('recipient_mobile', '9876543231')
            ->set('address_line_1', '14 Temple Street')
            ->set('city_id', $serviceArea->area->city_id)
            ->set('area_id', $serviceArea->area_id)
            ->set('service_area_id', $inactiveServiceArea->id)
            ->call('save')
            ->assertHasErrors(['service_area_id']);

        // Valid serviceable address saves AND updates WhatsApp customer's name (preserving null email).
        Livewire::actingAs($firstCustomer->user, 'webview')
            ->test(WebviewAddress::class)
            ->set('recipient_name', 'Kavitha Murthy')
            ->set('recipient_mobile', '9876543231')
            ->set('address_line_1', '14 Temple Street')
            ->set('landmark', 'Near Banyan Tree')
            ->set('city_id', $serviceArea->area->city_id)
            ->set('area_id', $serviceArea->area_id)
            ->set('service_area_id', $serviceArea->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Kavitha Murthy', $firstCustomer->user->fresh()->name);
        $this->assertNull($firstCustomer->user->fresh()->email);

        // Second WhatsApp customer with null email can also save corrected name without unique email collision.
        Livewire::actingAs($secondCustomer->user, 'webview')
            ->test(WebviewAddress::class)
            ->set('recipient_name', 'Suresh Gowda')
            ->set('recipient_mobile', '9876543232')
            ->set('address_line_1', '88 Park Road')
            ->set('city_id', $serviceArea->area->city_id)
            ->set('area_id', $serviceArea->area_id)
            ->set('service_area_id', $serviceArea->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Suresh Gowda', $secondCustomer->user->fresh()->name);
        $this->assertNull($secondCustomer->user->fresh()->email);
    }

    public function test_checkout_delivery_dates_address_switching_and_pay_button(): void
    {
        $profile = app(CustomerPortalService::class)->registerFromWhatsapp('Deepa', '+919876543240');
        $areaFree = $this->makeServiceArea(0);
        $areaPaid = $this->makeServiceArea(4000);
        $defaultAddr = $this->makeAddress($profile, $areaFree, 'Default Home');
        $workAddr = CustomerAddress::create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Work,
            'recipient_name' => 'Deepa',
            'recipient_mobile' => '+919876543240',
            'address_line_1' => 'Tech Park Office',
            'city_id' => $areaPaid->area->city_id,
            'area_id' => $areaPaid->area_id,
            'service_area_id' => $areaPaid->id,
            'city' => $areaPaid->area->city->name,
            'area' => $areaPaid->area->name,
            'pincode' => $areaPaid->pincode,
            'is_default' => false,
            'is_active' => true,
        ]);

        $category = Category::create(['name' => 'Essentials', 'slug' => 'essentials', 'is_active' => true]);
        [$onion, $onionPack] = $this->makeProduct($category, 'Sambar Onion', 'sambar-onion', 60000, '1.000');
        $this->stockProduct($onion, '20.000');
        app(CartService::class)->add($profile->user, $onion->id, $onionPack->id, 2); // ₹1,200

        Livewire::actingAs($profile->user, 'webview')
            ->test(WebviewCheckout::class)
            ->assertSet('customerAddressId', $defaultAddr->id)
            ->assertSet('scheduledDeliveryDate', '2026-12-22')
            ->assertSet('deliverySlot', DeliverySlot::Morning->value)
            ->assertSee('₹1,200')
            ->assertSee('Secure online payment via Razorpay')
            ->call('selectDeliveryDate', '2026-12-21') // Today is rejected
            ->assertHasErrors(['scheduledDeliveryDate'])
            ->call('selectDeliveryDate', '2026-12-24')
            ->assertHasNoErrors()
            ->assertSet('scheduledDeliveryDate', '2026-12-24')
            ->call('selectAddress', $workAddr->id)
            ->assertHasNoErrors()
            ->assertSee('₹1,240'); // ₹1,200 + ₹40 delivery fee
    }

    public function test_webview_js_has_no_browser_storage_and_webview_src_is_removed(): void
    {
        $this->assertDirectoryDoesNotExist(base_path('webview-src'));

        $jsFiles = File::allFiles(public_path('webview/js'));
        $this->assertNotEmpty($jsFiles);

        foreach ($jsFiles as $file) {
            if ($file->getFilename() === 'cashback-popup.js') {
                // The one deliberate exception (once-per-order popup); its storage calls are guarded in WhatsappWebviewStageW3Test.
                continue;
            }

            $contents = File::get($file->getPathname());
            $this->assertDoesNotMatchRegularExpression('/\b(localStorage|sessionStorage)\b/', $contents, $file->getFilename());
        }

        $pintConfig = File::get(base_path('pint.json'));
        $this->assertStringNotContainsString('webview-src', $pintConfig);
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(
        Category $category,
        string $name,
        string $slug,
        int $sellPaise,
        string $qty = '1.000',
        bool $isActive = true,
    ): array {
        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => strtoupper(str_replace('-', '', $slug)),
            'unit_quantity' => $qty,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellPaise + 1000,
            'selling_price_paise' => $sellPaise,
            'is_active' => $isActive,
            'short_description' => $name,
        ]);

        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => $qty,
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
            ['city_id' => $city->id, 'name' => 'W2 Hub Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'W2 Central Hub'],
            [
                'store_code' => 'W2HUB01',
                'contact_person' => 'Hub Lead',
                'mobile_number' => '9876500999',
                'email' => 'w2hub@naatibasket.test',
                'address' => 'Hub Rd',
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
            ['city_id' => $city->id, 'name' => 'Indiranagar W2'],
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

    private function makeAddress(
        CustomerProfile $profile,
        ServiceArea $serviceArea,
        string $line1 = '24 Harvest Road',
    ): CustomerAddress {
        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => $profile->user->name,
            'recipient_mobile' => $profile->user->mobile_number,
            'address_line_1' => $line1,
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
