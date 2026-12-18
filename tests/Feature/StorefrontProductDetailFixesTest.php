<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderStatus;
use App\Enums\ProductVerificationStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\LastMinuteAdditions\Index as LastMinuteAdditionsIndex;
use App\Models\Agronomist;
use App\Models\Area;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\DealCampaign;
use App\Models\LastMinuteAddition;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ProductVerification;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use App\Services\DealCampaignService;
use App\Services\LastMinuteAdditionService;
use App\Services\StorefrontCatalogueService;
use App\Services\StorefrontCheckoutService;
use App\Services\StorefrontRecommendationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontProductDetailFixesTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------------------------------------------------------------------
    // 1. Product detail add to cart
    // ---------------------------------------------------------------------

    public function test_detail_page_payload_carries_server_ids_the_cart_api_accepts(): void
    {
        [$customer] = $this->makeCustomer();
        [$product, $package] = $this->makeProduct('Detail Tomato', 5000);
        $second = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 9500,
            'actual_price_paise' => 10000,
            'is_default' => false,
            'display_order' => 2,
        ]);
        $this->stockProduct($product, '40.000');

        $payload = $this->cataloguePayload($this->actingAs($customer)->get(route('storefront.product', ['id' => $product->slug])));

        $this->assertSame($product->id, $payload['product']['productId']);
        $packIds = array_column($payload['product']['packs'], 'id');
        $this->assertSame([$package->id, $second->id], $packIds);
        $this->assertSame($package->id, $payload['product']['defaultPackId']);

        $this->actingAs($customer)
            ->postJson(route('storefront.cart.items.store'), [
                'product_id' => $payload['product']['productId'],
                'product_package_id' => $second->id,
                'quantity' => 3,
            ])
            ->assertCreated()
            ->assertJsonPath('count', 3);

        $item = CartItem::query()->firstOrFail();
        $this->assertSame($product->id, $item->product_id);
        $this->assertSame($second->id, $item->product_package_id);
        $this->assertSame(3, (int) $item->quantity);
    }

    public function test_adding_the_same_package_again_merges_the_line_and_respects_stock(): void
    {
        [$customer] = $this->makeCustomer();
        [$product, $package] = $this->makeProduct('Merge Tomato', 5000);
        $this->stockProduct($product, '4.000');

        $this->actingAs($customer)
            ->postJson(route('storefront.cart.items.store'), [
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'quantity' => 2,
            ])->assertCreated();

        $this->actingAs($customer)
            ->postJson(route('storefront.cart.items.store'), [
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'quantity' => 1,
            ])->assertSuccessful()->assertJsonPath('count', 3);

        $this->assertSame(1, CartItem::query()->count());

        // Requests beyond stock are clamped to what is available, never exceeded.
        $this->actingAs($customer)
            ->postJson(route('storefront.cart.items.store'), [
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'quantity' => 5,
            ])->assertSuccessful()->assertJsonPath('count', 4);

        // At the limit, a further add is rejected with a clear message.
        $this->actingAs($customer)
            ->postJson(route('storefront.cart.items.store'), [
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'quantity' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('quantity');

        $this->assertSame(4, app(CartService::class)->totalQuantityForUser($customer));
        $this->assertSame(1, CartItem::query()->count());
    }

    public function test_guest_cannot_add_through_the_account_cart_api(): void
    {
        [$product, $package] = $this->makeProduct('Guest Tomato', 5000);
        $this->stockProduct($product, '10.000');

        $this->postJson(route('storefront.cart.items.store'), [
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'quantity' => 1,
        ])->assertUnauthorized();

        $this->assertSame(0, CartItem::query()->count());
    }

    // ---------------------------------------------------------------------
    // 2. You May Also Like
    // ---------------------------------------------------------------------

    public function test_related_products_prefer_unpurchased_items_in_categories_the_customer_buys(): void
    {
        $veg = $this->makeCategory('Rel Vegetables');
        $fruit = $this->makeCategory('Rel Fruits');
        [$current] = $this->makeProduct('Rel Tomato', 5000, $veg);
        [$carrot] = $this->makeProduct('Rel Carrot', 4000, $veg);
        [$apple] = $this->makeProduct('Rel Apple', 50000, $fruit);
        [$mango] = $this->makeProduct('Rel Mango', 6000, $fruit);
        foreach ([$current, $carrot, $apple, $mango] as $product) {
            $this->stockProduct($product, '60.000');
        }

        [$buyer, $buyerProfile] = $this->makeCustomer();
        $this->placeOrder($buyer, $buyerProfile, $apple, 2);

        $related = app(StorefrontRecommendationService::class)->relatedFor($current, $buyer->fresh());
        $ids = array_column($related, 'productId');

        $this->assertNotContains($current->id, $ids, 'Current product excluded.');
        $this->assertNotContains($apple->id, $ids, 'Already purchased product excluded.');
        $this->assertSame($mango->id, $ids[0], 'Purchased category ranks first.');
        $this->assertContains($carrot->id, $ids);
        $this->assertLessThanOrEqual(StorefrontRecommendationService::LIMIT, count($ids));
    }

    public function test_guest_and_new_customer_fall_back_to_current_category_and_never_see_other_customers_history(): void
    {
        $veg = $this->makeCategory('Fallback Vegetables');
        $fruit = $this->makeCategory('Fallback Fruits');
        [$current] = $this->makeProduct('Fallback Tomato', 5000, $veg);
        [$carrot] = $this->makeProduct('Fallback Carrot', 4000, $veg);
        [$apple] = $this->makeProduct('Fallback Apple', 50000, $fruit);
        foreach ([$current, $carrot, $apple] as $product) {
            $this->stockProduct($product, '60.000');
        }

        [$buyer, $buyerProfile] = $this->makeCustomer();
        $this->placeOrder($buyer, $buyerProfile, $apple, 2);
        [$newcomer] = $this->makeCustomer();

        $service = app(StorefrontRecommendationService::class);
        $guestIds = array_column($service->relatedFor($current, null), 'productId');
        $newcomerIds = array_column($service->relatedFor($current, $newcomer->fresh()), 'productId');

        $this->assertSame($carrot->id, $guestIds[0], 'Same category first for guests.');
        $this->assertContains($apple->id, $guestIds, "Another customer's purchase has no influence on guests.");
        $this->assertSame($guestIds, $newcomerIds, 'New customers get the guest fallback.');
    }

    public function test_related_products_exclude_inactive_and_out_of_stock_and_empty_state_is_an_empty_list(): void
    {
        $veg = $this->makeCategory('Empty Rel Vegetables');
        [$current] = $this->makeProduct('Only Tomato', 5000, $veg);
        [$inactive] = $this->makeProduct('Inactive Carrot', 4000, $veg);
        [$noStock] = $this->makeProduct('No Stock Beans', 4000, $veg);
        $this->stockProduct($current, '10.000');
        $this->stockProduct($inactive, '10.000');
        $inactive->forceFill(['is_active' => false])->save();

        $this->assertSame([], app(StorefrontRecommendationService::class)->relatedFor($current, null));

        $payload = $this->cataloguePayload($this->get(route('storefront.product', ['id' => $current->slug])));
        $this->assertSame([], $payload['related']);
        $this->assertNotContains($noStock->id, array_column($payload['related'], 'productId'));
    }

    public function test_detail_page_embeds_related_products_for_the_viewer(): void
    {
        $veg = $this->makeCategory('Embed Vegetables');
        [$current] = $this->makeProduct('Embed Tomato', 5000, $veg);
        [$carrot] = $this->makeProduct('Embed Carrot', 4000, $veg);
        $this->stockProduct($current, '10.000');
        $this->stockProduct($carrot, '10.000');

        $payload = $this->cataloguePayload($this->get(route('storefront.product', ['id' => $current->slug])));

        $this->assertSame([$carrot->id], array_column($payload['related'], 'productId'));
    }

    // ---------------------------------------------------------------------
    // 3. Agronomist verification
    // ---------------------------------------------------------------------

    public function test_agronomist_is_embedded_only_for_a_current_approved_verification_by_an_active_agronomist(): void
    {
        [$product] = $this->makeProduct('Verified Spinach', 3000);
        $this->stockProduct($product, '10.000');

        $none = $this->cataloguePayload($this->get(route('storefront.product', ['id' => $product->slug])));
        $this->assertNull($none['product']['agronomist'], 'No verification record.');

        $agronomist = $this->makeAgronomist();
        $verification = $this->makeVerification($product, $agronomist, ProductVerificationStatus::Assigned);

        foreach ([
            ProductVerificationStatus::Assigned,
            ProductVerificationStatus::SubmittedVerified,
            ProductVerificationStatus::RejectedByAdmin,
            ProductVerificationStatus::ReturnedByAdmin,
        ] as $status) {
            $verification->forceFill(['status' => $status])->save();
            $payload = $this->cataloguePayload($this->get(route('storefront.product', ['id' => $product->slug])));
            $this->assertNull($payload['product']['agronomist'], "Status {$status->value} must hide the card.");
        }

        $verification->forceFill(['status' => ProductVerificationStatus::ApprovedByAdmin])->save();
        $payload = $this->cataloguePayload($this->get(route('storefront.product', ['id' => $product->slug])));
        $this->assertSame('Dr. Asha Menon', $payload['product']['agronomist']['name']);
        $this->assertSame('MSc Agronomy', $payload['product']['agronomist']['qualification']);
        $this->assertSame('ICAR Certified', $payload['product']['agronomist']['credentials']);
        $this->assertSame('Grown without synthetic pesticides.', $payload['product']['agronomist']['message']);
        $this->assertSame('15 Dec 2026', $payload['product']['agronomist']['verifiedOn']);

        $verification->forceFill(['is_current' => false])->save();
        $payload = $this->cataloguePayload($this->get(route('storefront.product', ['id' => $product->slug])));
        $this->assertNull($payload['product']['agronomist'], 'Revoked (non-current) verification hides the card.');

        $verification->forceFill(['is_current' => true])->save();
        $agronomist->forceFill(['is_active' => false])->save();
        $payload = $this->cataloguePayload($this->get(route('storefront.product', ['id' => $product->slug])));
        $this->assertNull($payload['product']['agronomist'], 'Inactive agronomist hides the card.');
    }

    public function test_agronomist_card_has_no_hardcoded_demo_content(): void
    {
        foreach (['resources/storefront/js', 'public/storefront/js'] as $directory) {
            $content = file_get_contents(base_path($directory.'/data/product-content.js'))
                .file_get_contents(base_path($directory.'/pages/product.js'));

            $this->assertStringNotContainsString('PLACEHOLDER CONTENT', $content);
            $this->assertStringNotContainsString('Kavitha', $content);
            $this->assertStringNotContainsString('export const AGRONOMIST', $content);
        }
    }

    // ---------------------------------------------------------------------
    // 4. Last-Minute Additions
    // ---------------------------------------------------------------------

    public function test_two_eligible_lma_products_are_both_presented_and_ineligible_ones_are_not(): void
    {
        [$brinjal] = $this->makeProduct('Lma Brinjal', 3000);
        [$tomato] = $this->makeProduct('Lma Browser Tomato', 4000);
        [$inactiveOffer] = $this->makeProduct('Lma Inactive Offer', 3000);
        [$expired] = $this->makeProduct('Lma Expired', 3000);
        [$future] = $this->makeProduct('Lma Future', 3000);
        [$noStock] = $this->makeProduct('Lma No Stock', 3000);
        [$unpublished] = $this->makeProduct('Lma Unpublished', 3000);
        foreach ([$brinjal, $tomato, $inactiveOffer, $expired, $future, $unpublished] as $product) {
            $this->stockProduct($product, '20.000');
        }
        $unpublished->forceFill(['is_active' => false])->save();

        $this->makeOffer($brinjal, now()->subHour(), now()->addDay(), true, 1);
        $this->makeOffer($tomato, now()->subHour(), now()->addDay(), true, 2);
        $this->makeOffer($inactiveOffer, now()->subHour(), now()->addDay(), false, 3);
        $this->makeOffer($expired, now()->subDays(2), now()->subHour(), true, 4);
        $this->makeOffer($future, now()->addDay(), now()->addDays(2), true, 5);
        $this->makeOffer($noStock, now()->subHour(), now()->addDay(), true, 6);
        $this->makeOffer($unpublished, now()->subHour(), now()->addDay(), true, 7);

        $presented = app(LastMinuteAdditionService::class)->presentForCart(
            app(StorefrontCatalogueService::class),
            app(CartService::class),
            [],
        );

        $this->assertSame([$brinjal->id, $tomato->id], array_column($presented, 'productId'));

        $payload = $this->cataloguePayload($this->get(route('storefront.home')));
        $this->assertSame([$brinjal->id, $tomato->id], array_column($payload['lastMinuteAdditions'], 'productId'));
    }

    public function test_admin_explains_why_an_active_lma_is_hidden_on_the_storefront(): void
    {
        [$brinjal] = $this->makeProduct('Admin Brinjal', 3000);
        [$tomato] = $this->makeProduct('Admin Browser Tomato', 4000);
        $this->stockProduct($tomato, '20.000');
        $hidden = $this->makeOffer($brinjal, now()->subHour(), now()->addDay(), true, 1);
        $shown = $this->makeOffer($tomato, now()->subHour(), now()->addDay(), true, 2);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $evaluation = app(LastMinuteAdditionService::class)->evaluateStorefrontEligibility($hidden, app(CartService::class));
        $this->assertNull($evaluation['product']);
        $this->assertSame('Out of stock', $evaluation['reason']);
        $this->assertNull(app(LastMinuteAdditionService::class)->evaluateStorefrontEligibility($shown, app(CartService::class))['reason']);

        Livewire::actingAs($admin)
            ->test(LastMinuteAdditionsIndex::class)
            ->assertSeeHtml('data-testid="lma-storefront-block-'.$hidden->id.'"')
            ->assertSee('Hidden on storefront: Out of stock')
            ->assertDontSeeHtml('data-testid="lma-storefront-block-'.$shown->id.'"');
    }

    // ---------------------------------------------------------------------
    // 5. Deal of the Day
    // ---------------------------------------------------------------------

    public function test_live_deal_is_shown_consistently_on_listing_detail_and_cart(): void
    {
        [$customer] = $this->makeCustomer();
        [$onion, $package] = $this->makeProduct('Deal Onion', 5000);
        $this->stockProduct($onion, '100.000');
        $this->makeDeal($onion, 4000);

        $home = $this->cataloguePayload($this->get(route('storefront.home')));
        $card = collect($home['products'])->firstWhere('productId', $onion->id);
        $detail = $this->cataloguePayload($this->get(route('storefront.product', ['id' => $onion->slug])))['product'];

        foreach ([$card, $detail] as $payload) {
            $this->assertSame(40, $payload['price']);
            $this->assertSame(50, $payload['mrp']);
            $this->assertTrue($payload['isDeal']);
            $this->assertSame('Deal of the Day', $payload['tag']);
            $this->assertSame(4000, $payload['selling_price_paise']);
            $this->assertSame(40, $payload['packs'][0]['price']);
            $this->assertSame(50, $payload['packs'][0]['mrp']);
        }

        $carts = app(CartService::class);
        $carts->add($customer, $onion->id, $package->id, 3);
        $line = $carts->summarizeForUser($customer)['lines'][0];

        $this->assertSame(4000, $line['unit_price_paise']);
        $this->assertSame(5000, $line['regular_unit_price_paise']);
        $this->assertSame(12000, $line['line_total_paise']);
        $this->assertTrue($line['is_deal']);
    }

    public function test_expired_and_future_deals_do_not_override_regular_pricing(): void
    {
        [$expiredProduct, $expiredPackage] = $this->makeProduct('Expired Deal Onion', 5000);
        [$futureProduct] = $this->makeProduct('Future Deal Onion', 5000);
        $this->stockProduct($expiredProduct, '50.000');
        $this->stockProduct($futureProduct, '50.000');
        $this->makeDeal($expiredProduct, 4000, now()->subHour(), now()->addHour());
        $this->makeDeal($futureProduct, 4000, now()->addHour(), now()->addHours(5));

        [$customer] = $this->makeCustomer();
        app(CartService::class)->add($customer, $expiredProduct->id, $expiredPackage->id, 1);

        // Future deal: not started yet.
        $futureDetail = $this->cataloguePayload($this->get(route('storefront.product', ['id' => $futureProduct->slug])))['product'];
        $this->assertFalse($futureDetail['isDeal']);
        $this->assertSame(50, $futureDetail['price']);
        $this->assertSame(5000, $futureDetail['selling_price_paise']);

        // Expired deal: window closes at 11:00 (exclusive), so move past it.
        Carbon::setTestNow(Carbon::parse('2026-12-15 11:00:00', 'Asia/Kolkata'));
        $expiredDetail = $this->cataloguePayload($this->get(route('storefront.product', ['id' => $expiredProduct->slug])))['product'];
        $this->assertFalse($expiredDetail['isDeal']);
        $this->assertSame(50, $expiredDetail['price']);

        $line = app(CartService::class)->summarizeForUser($customer)['lines'][0];
        $this->assertSame(5000, $line['unit_price_paise']);
        $this->assertFalse($line['is_deal']);

        // The future deal goes live once its window opens and the minute sweep arms its guard.
        Carbon::setTestNow(Carbon::parse('2026-12-15 11:30:00', 'Asia/Kolkata'));
        Artisan::call('deals:sweep-guards');
        $liveDetail = $this->cataloguePayload($this->get(route('storefront.product', ['id' => $futureProduct->slug])))['product'];
        $this->assertTrue($liveDetail['isDeal']);
        $this->assertSame(40, $liveDetail['price']);
    }

    public function test_checkout_charges_the_deal_price_and_snapshots_the_deal_on_the_order(): void
    {
        [$customer, $profile] = $this->makeCustomer();
        [$onion, $package] = $this->makeProduct('Checkout Deal Onion', 5000);
        $this->stockProduct($onion, '200.000');
        $campaign = $this->makeDeal($onion, 4000);
        app(CartService::class)->add($customer, $onion->id, $package->id, 30);

        $order = $this->placeCartOrder($customer, $profile, 'deal-key-1');

        $this->assertSame(150000, $order->subtotal_paise);
        $this->assertSame(30000, $order->deal_discount_paise);
        $this->assertSame(30000, $order->discount_paise);
        $this->assertSame(120000, $order->payable_amount_paise - $order->delivery_charge_paise);

        $line = $order->items->first();
        $this->assertSame(4000, $line->unit_price_paise);
        $this->assertSame(5000, $line->regular_unit_price_paise);
        $this->assertSame(4000, $line->deal_unit_price_paise);
        $this->assertSame(30000, $line->deal_discount_paise);
        $this->assertSame(120000, $line->net_line_paise);
        $this->assertNotNull($line->deal_campaign_product_id);
        $this->assertSame($campaign->id, $line->dealCampaignProduct->deal_campaign_id);
    }

    public function test_checkout_revalidates_the_deal_window_on_the_server(): void
    {
        [$customer, $profile] = $this->makeCustomer();
        [$onion, $package] = $this->makeProduct('Window Deal Onion', 5000);
        $this->stockProduct($onion, '200.000');
        $this->makeDeal($onion, 4000, now()->subHour(), now()->addHour());
        app(CartService::class)->add($customer, $onion->id, $package->id, 30);

        Carbon::setTestNow(Carbon::parse('2026-12-15 11:00:00', 'Asia/Kolkata'));
        $order = $this->placeCartOrder($customer, $profile, 'deal-key-expired');

        $this->assertSame(150000, $order->subtotal_paise);
        $this->assertSame(0, $order->deal_discount_paise);
        $this->assertSame(5000, $order->items->first()->unit_price_paise);
        $this->assertNull($order->items->first()->deal_campaign_product_id);
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function cataloguePayload($response): array
    {
        $response->assertOk();
        $this->assertSame(1, preg_match('#<script type="application/json" id="naati-catalogue-data">\s*(.*?)\s*</script>#s', $response->getContent(), $matches));

        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(): array
    {
        $this->sequence++;
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create([
            'user_id' => $user->id,
            'customer_code' => 'CUST-PDF-'.$this->sequence,
        ]);

        return [$user, $profile];
    }

    private function makeCategory(string $name): Category
    {
        return Category::query()->create([
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'is_active' => true,
            'display_order' => 1,
            'depth' => 0,
        ]);
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, int $sellPaise, ?Category $category = null): array
    {
        $this->sequence++;
        $category ??= Category::query()->firstOrCreate(
            ['slug' => 'pdf-fixes-default'],
            ['name' => 'Default Greens', 'is_active' => true, 'display_order' => 1, 'depth' => 0],
        );
        $slug = str($name)->slug()->toString().'-'.$this->sequence;

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'PDF-'.strtoupper(substr(md5($slug), 0, 8)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellPaise + 1000,
            'selling_price_paise' => $sellPaise,
            'is_active' => true,
            'short_description' => $name,
        ]);

        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => 1,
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
            ['city_id' => $city->id, 'name' => 'PDF Fixes Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'PDF Fixes Hub'],
            [
                'store_code' => 'PDF001',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500777',
                'email' => 'pdffixes@naatibasket.test',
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

    private function makeAgronomist(): Agronomist
    {
        return Agronomist::query()->create([
            'agronomist_code' => 'AGR-PDF-1',
            'name' => 'Dr. Asha Menon',
            'qualification' => 'MSc Agronomy',
            'credentials' => 'ICAR Certified',
            'short_bio' => 'Grown without synthetic pesticides.',
            'is_active' => true,
        ]);
    }

    private function makeVerification(Product $product, Agronomist $agronomist, ProductVerificationStatus $status): ProductVerification
    {
        return ProductVerification::query()->create([
            'product_id' => $product->id,
            'agronomist_id' => $agronomist->id,
            'status' => $status,
            'verified_at' => '2026-12-15',
            'is_current' => true,
        ]);
    }

    private function makeOffer(Product $product, $startsAt, $endsAt, bool $active, int $order): LastMinuteAddition
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        return LastMinuteAddition::query()->create([
            'product_id' => $product->id,
            'display_order' => $order,
            'is_active' => $active,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
    }

    private function makeDeal(Product $product, int $dealPaise, $startsAt = null, $endsAt = null): DealCampaign
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);

        return app(DealCampaignService::class)->createCampaign($admin, [
            'title' => 'Deal '.$product->name,
            'starts_at' => ($startsAt ?? now()->subHour())->format('Y-m-d H:i:s'),
            'ends_at' => ($endsAt ?? now()->addHours(6))->format('Y-m-d H:i:s'),
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => $dealPaise],
            ],
        ]);
    }

    private function makeServiceArea(): ServiceArea
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $city->forceFill(['is_active' => true])->save();
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'PDF Checkout Area'],
            ['is_active' => true],
        );
        $area->forceFill(['is_active' => true])->save();

        return ServiceArea::query()->firstOrCreate(
            ['area_id' => $area->id, 'pincode' => '560291'],
            ['delivery_charge_paise' => 0, 'is_active' => true],
        )->fresh(['area.city']);
    }

    private function makeAddress(CustomerProfile $profile): CustomerAddress
    {
        $serviceArea = $this->makeServiceArea();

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

    private function placeCartOrder(User $customer, CustomerProfile $profile, string $key): Order
    {
        $address = $this->makeAddress($profile);

        return app(StorefrontCheckoutService::class)->placeStorefrontOrder($customer, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => $key,
        ])->load('items');
    }

    private function placeOrder(User $customer, CustomerProfile $profile, Product $product, int $quantity): Order
    {
        $package = $product->packages()->firstOrFail();
        app(CartService::class)->add($customer, $product->id, $package->id, $quantity);

        $order = $this->placeCartOrder($customer, $profile, 'order-'.$customer->id.'-'.$product->id);
        $order->forceFill(['order_status' => OrderStatus::Placed])->save();

        return $order;
    }
}
