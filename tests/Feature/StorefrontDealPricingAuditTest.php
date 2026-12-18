<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CouponApplicationMode;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\Orders as StorefrontOrders;
use App\Models\Area;
use App\Models\Cart;
use App\Models\CartWeeklyBasketLine;
use App\Models\Category;
use App\Models\City;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\DealCampaign;
use App\Models\DealCampaignProduct;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Models\WeeklyBasket;
use App\Services\CartGiftService;
use App\Services\CartService;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\DealCampaignService;
use App\Services\InvoiceService;
use App\Services\OrderMerchandiseRefundAccounting;
use App\Services\StorefrontCartPromotionService;
use App\Services\StorefrontCheckoutService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Deal of the Day price in integer paise across cart, promotions, checkout, order snapshots,
 * order/invoice presentation and refunds.
 */
class StorefrontDealPricingAuditTest extends TestCase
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

    public function test_deal_with_manual_coupon_on_another_product_totals_exactly_and_snapshots_per_line(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$onion, $onionPack] = $this->makeProduct('Aud Onion', 5000);
        [$carrot, $carrotPack] = $this->makeProduct('Aud Carrot', 4000);
        $this->stock($onion);
        $this->stock($carrot);
        $this->makeDeal($onion, 4000);
        $this->makePercentCoupon('AUD10', 1000, [$carrot->id]);

        app(CartService::class)->add($user, $onion->id, $onionPack->id, 30);
        app(CartService::class)->add($user, $carrot->id, $carrotPack->id, 10);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'AUD10');
        $this->assertSame(190000, $priced['merchandise_subtotal_paise']);
        $this->assertSame(30000, $priced['deal_discount_paise']);
        $this->assertSame(4000, $priced['coupon_discount_paise']);
        $this->assertSame(34000, $priced['discount_paise']);
        $this->assertSame(156000, $priced['merchandise_net_paise']);

        $order = $this->place($user, $profile, 'aud-coupon', 'AUD10');

        $this->assertSame(190000, $order->subtotal_paise);
        $this->assertSame(30000, $order->deal_discount_paise);
        $this->assertSame(4000, $order->coupon_discount_paise);
        $this->assertSame(34000, $order->discount_paise);
        $this->assertSame(156000, $order->payable_amount_paise - $order->delivery_charge_paise);

        $lines = $order->items->keyBy('product_id');
        $this->assertSame(
            [150000, 30000, 0, 120000, 4000, 5000, 4000],
            [
                (int) $lines[$onion->id]->line_subtotal_paise,
                (int) $lines[$onion->id]->deal_discount_paise,
                (int) $lines[$onion->id]->main_coupon_discount_paise,
                (int) $lines[$onion->id]->net_line_paise,
                (int) $lines[$onion->id]->deal_unit_price_paise,
                (int) $lines[$onion->id]->regular_unit_price_paise,
                (int) $lines[$onion->id]->deal_unit_price_paise,
            ],
        );
        $this->assertSame(0, (int) $lines[$carrot->id]->deal_discount_paise);
        $this->assertSame(4000, (int) $lines[$carrot->id]->main_coupon_discount_paise);
        $this->assertSame(36000, (int) $lines[$carrot->id]->net_line_paise);
        $this->assertSame(156000, (int) $order->items->sum('net_line_paise'));
    }

    public function test_storefront_deal_line_keeps_regular_unit_price_and_stores_the_charged_deal_price_separately(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$onion, $onionPack] = $this->makeProduct('Aud Unit Onion', 5000);
        $this->stock($onion);
        $this->makeDeal($onion, 4000);
        app(CartService::class)->add($user, $onion->id, $onionPack->id, 30);

        $order = $this->place($user, $profile, 'aud-unit', null);
        $item = $order->items->firstOrFail();

        // Phase 10 convention (same as OrderService): unit_price_paise is the regular price.
        $this->assertSame(5000, (int) $item->unit_price_paise);
        $this->assertSame(5000, (int) $item->regular_unit_price_paise);
        $this->assertSame(4000, (int) $item->deal_unit_price_paise);
        $this->assertSame(150000, (int) $item->line_subtotal_paise);
        $this->assertSame((int) $item->unit_price_paise * 30, (int) $item->line_subtotal_paise);
        $this->assertSame(30000, (int) $item->deal_discount_paise);
        $this->assertSame((int) $item->deal_unit_price_paise * 30, (int) $item->line_subtotal_paise - (int) $item->deal_discount_paise);
        $this->assertSame(120000, (int) $item->net_line_paise);
        $this->assertSame(120000, $item->merchandiseNetPaise());
        $this->assertSame(150000, (int) $order->subtotal_paise);
        $this->assertSame(30000, (int) $order->discount_paise);
        $this->assertSame(120000, (int) $order->payable_amount_paise - (int) $order->delivery_charge_paise);
    }

    public function test_deal_line_is_presented_with_regular_and_charged_prices_in_order_views_and_invoice_snapshot(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$onion, $onionPack] = $this->makeProduct('Aud Display Onion', 5000);
        $this->stock($onion);
        $this->makeDeal($onion, 4000);
        app(CartService::class)->add($user, $onion->id, $onionPack->id, 30);
        $order = $this->place($user, $profile, 'aud-display', null);
        $item = $order->items->firstOrFail();

        Livewire::actingAs($user)
            ->test(StorefrontOrders::class)
            ->call('openOrder', $order->order_code)
            ->assertSeeHtml('data-testid="order-item-deal-unit-'.$item->id.'"')
            ->assertSee('Deal Discount');

        $this->actingAs($user)
            ->withSession(['storefront.confirmed_order_code' => $order->order_code])
            ->get(route('storefront.order-confirmation'))
            ->assertOk()
            ->assertSeeHtml('data-testid="confirmation-item-deal-'.$item->id.'"')
            ->assertSeeHtml('data-testid="confirmation-deal-discount"');

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::SuperAdmin->value);
        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSeeHtml('data-testid="admin-order-item-unit-'.$item->id.'"')
            ->assertSeeHtml('data-testid="admin-order-deal-discount"');

        $snapshot = (new ReflectionMethod(InvoiceService::class, 'lineSnapshot'))
            ->invoke(app(InvoiceService::class), $item);
        $this->assertSame(5000, $snapshot['unit_price_paise']);
        $this->assertSame(4000, $snapshot['deal_unit_price_paise']);
        $this->assertSame(30000, $snapshot['deal_discount_paise']);
        $this->assertSame(150000, $snapshot['line_subtotal_paise']);
        $this->assertSame(120000, $snapshot['net_line_paise']);
    }

    public function test_coupon_that_only_targets_the_deal_product_gives_no_discount(): void
    {
        [$user] = $this->makeCustomer();
        [$onion, $onionPack] = $this->makeProduct('Aud Only Onion', 5000);
        $this->stock($onion);
        $this->makeDeal($onion, 4000);
        $this->makePercentCoupon('AUDONION', 2000, [$onion->id]);
        app(CartService::class)->add($user, $onion->id, $onionPack->id, 30);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'AUDONION');

        $this->assertSame(0, $priced['coupon_discount_paise']);
        $this->assertSame(30000, $priced['deal_discount_paise']);
        $this->assertSame(120000, $priced['merchandise_net_paise']);
    }

    public function test_automatic_offer_is_not_offered_for_a_deal_only_cart(): void
    {
        [$user] = $this->makeCustomer();
        [$onion, $onionPack] = $this->makeProduct('Aud Auto Onion', 5000);
        [$carrot, $carrotPack] = $this->makeProduct('Aud Auto Carrot', 4000);
        $this->stock($onion);
        $this->stock($carrot);
        $this->makeDeal($onion, 4000);
        $coupon = $this->makePercentCoupon('AUDAUTO', 1000, [$onion->id]);
        $coupon->forceFill(['application_mode' => CouponApplicationMode::Automatic])->save();

        app(CartService::class)->add($user, $onion->id, $onionPack->id, 30);
        $dealOnly = app(StorefrontCartPromotionService::class)->priceForUser($user, null);
        $this->assertSame([], $dealOnly['available_automatic_offers']);

        $coupon->products()->sync([$carrot->id]);
        app(CartService::class)->add($user, $carrot->id, $carrotPack->id, 10);
        $withCarrot = app(StorefrontCartPromotionService::class)->priceForUser($user->fresh(), null);
        $this->assertCount(1, $withCarrot['available_automatic_offers']);
    }

    public function test_multiple_packages_use_proportional_deal_price_in_exact_paise(): void
    {
        $deals = app(DealCampaignService::class);
        [$product, $oneKg] = $this->makeProduct('Aud Multi', 5000);
        $twoKg = ProductPackage::create([
            'product_id' => $product->id, 'quantity' => 2, 'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 9500, 'actual_price_paise' => 10000, 'is_default' => false, 'display_order' => 2,
        ]);
        $fiveKg = ProductPackage::create([
            'product_id' => $product->id, 'quantity' => 5, 'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 20000, 'actual_price_paise' => 21000, 'is_default' => false, 'display_order' => 3,
        ]);
        $this->makeDeal($product, 4000);
        $row = $deals->liveDealsForProducts([$product])[$product->id];

        // Reference pack: exact deal price. 2 kg (bulk priced): 9500 * 4000 / 5000 = 7600. 5 kg: 16000.
        $this->assertSame(4000, $deals->packageDealPrice($product, $oneKg, $row)['deal_unit_paise']);
        $this->assertSame(7600, $deals->packageDealPrice($product, $twoKg, $row)['deal_unit_paise']);
        $this->assertSame(16000, $deals->packageDealPrice($product, $fiveKg, $row)['deal_unit_paise']);

        // Half-up rounding: reference 100, deal 90, pack 15 -> 13.5 -> 14 (still below 15).
        $odd = new ProductPackage(['selling_price_paise' => 15]);
        $refProduct = new Product(['selling_price_paise' => 100]);
        $refRow = new DealCampaignProduct(['deal_price_paise' => 90]);
        $this->assertSame(14, $deals->packageDealPrice($refProduct, $odd, $refRow)['deal_unit_paise']);
        // No strictly lower price -> no deal: pack 5 -> 4.5 -> 5 (not below 5).
        $this->assertNull($deals->packageDealPrice($refProduct, new ProductPackage(['selling_price_paise' => 5]), $refRow));
    }

    public function test_coupon_eligibility_follows_the_selected_package_not_the_whole_product(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$product, $referencePack] = $this->makeProduct('Aud Package Specific', 100000);
        $smallPack = ProductPackage::create([
            'product_id' => $product->id, 'quantity' => 2, 'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 400, 'actual_price_paise' => 500, 'is_default' => false, 'display_order' => 2,
        ]);
        $this->stock($product);
        // Reference pack: 100000 -> 99900. Small pack: round(400 * 99900 / 100000) = 400, so no deal applies to it.
        $this->makeDeal($product, 99900);
        $this->makePercentCoupon('AUDPKG', 1000, [$product->id]);

        app(CartService::class)->add($user, $product->id, $referencePack->id, 1);
        app(CartService::class)->add($user, $product->id, $smallPack->id, 10);

        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, 'AUDPKG');
        $this->assertSame(104000, $priced['merchandise_subtotal_paise']);
        $this->assertSame(100, $priced['deal_discount_paise']);
        // 10% of the non-deal small packs only (4000); the deal reference pack is not discounted twice.
        $this->assertSame(400, $priced['coupon_discount_paise']);
        $this->assertSame(500, $priced['discount_paise']);
        $this->assertSame(103500, $priced['merchandise_net_paise']);
        $this->assertSame(4000, (int) $priced['coupon_calculation']['eligible_subtotal_paise']);

        $order = $this->place($user, $profile, 'aud-pkg', 'AUDPKG');
        $reference = $order->items->firstWhere('product_package_id', $referencePack->id);
        $small = $order->items->firstWhere('product_package_id', $smallPack->id);

        $this->assertSame([100000, 100, 0, 99900, 99900], [
            (int) $reference->line_subtotal_paise, (int) $reference->deal_discount_paise,
            (int) $reference->main_coupon_discount_paise, (int) $reference->net_line_paise,
            (int) $reference->deal_unit_price_paise,
        ]);
        $this->assertSame([4000, 0, 400, 3600], [
            (int) $small->line_subtotal_paise, (int) $small->deal_discount_paise,
            (int) $small->main_coupon_discount_paise, (int) $small->net_line_paise,
        ]);
        $this->assertNull($small->deal_unit_price_paise);
        $this->assertSame(500, (int) $order->discount_paise);
        $this->assertSame(103500, (int) $order->items->sum('net_line_paise'));

        // Refund accounting weights by each line's own net, so the deal status of the pack is respected.
        $allocations = app(OrderMerchandiseRefundAccounting::class)->autoAllocateMerchandise($order->items, 3600);
        $this->assertSame(3600, array_sum(array_column($allocations, 'amount_paise')));
    }

    public function test_automatic_offer_for_a_product_is_available_when_only_a_non_deal_package_is_in_the_cart(): void
    {
        [$user] = $this->makeCustomer();
        [$product, $referencePack] = $this->makeProduct('Aud Auto Package', 100000);
        $smallPack = ProductPackage::create([
            'product_id' => $product->id, 'quantity' => 2, 'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 400, 'actual_price_paise' => 500, 'is_default' => false, 'display_order' => 2,
        ]);
        $this->stock($product);
        $this->makeDeal($product, 99900);
        $coupon = $this->makePercentCoupon('AUDAUTOPKG', 1000, [$product->id]);
        $coupon->forceFill(['application_mode' => CouponApplicationMode::Automatic])->save();

        app(CartService::class)->add($user, $product->id, $referencePack->id, 1);
        $dealOnly = app(StorefrontCartPromotionService::class)->priceForUser($user, null);
        $this->assertSame([], $dealOnly['available_automatic_offers']);

        app(CartService::class)->add($user, $product->id, $smallPack->id, 10);
        $withSmallPack = app(StorefrontCartPromotionService::class)->priceForUser($user->fresh(), null);
        $this->assertCount(1, $withSmallPack['available_automatic_offers']);
    }

    public function test_weekly_basket_is_not_repriced_and_gift_threshold_uses_charged_subtotal(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$onion, $onionPack] = $this->makeProduct('Aud Gift Onion', 5000);
        [$giftProduct, $giftPack] = $this->makeProduct('Aud Gift Item', 1000);
        $this->stock($onion);
        $this->stock($giftProduct);
        $this->makeDeal($onion, 4000);
        app(CartService::class)->add($user, $onion->id, $onionPack->id, 30);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $rule = app(CartGiftService::class)->createRule($admin, [
            'name' => 'Aud Gift',
            'threshold_paise' => 130000,
            'product_id' => $giftProduct->id,
            'product_package_id' => $giftPack->id,
        ]);

        // Regular merchandise is 150000, charged merchandise is 120000: below the 130000 threshold.
        $summary = app(CartService::class)->summarizeForUser($user);
        $this->assertSame(120000, $summary['purchasable_subtotal_paise']);
        $panel = app(CartGiftService::class)->presentForUser($user, $summary['purchasable_subtotal_paise']);
        $this->assertFalse(collect($panel['rules'] ?? [])->contains(fn ($row) => ($row['can_claim'] ?? false) === true));

        $claimRefused = false;
        try {
            app(CartGiftService::class)->claim($user, $rule->id);
        } catch (ValidationException) {
            $claimRefused = true;
        }
        $this->assertTrue($claimRefused);

        // A weekly basket keeps its own fixed price and is not touched by the deal.
        $basket = WeeklyBasket::factory()->create([
            'name' => 'Aud Basket', 'selling_price_paise' => 40000, 'mrp_paise' => 45000,
            'is_active' => true, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(),
        ]);
        $cart = Cart::query()->where('user_id', $user->id)->firstOrFail();
        CartWeeklyBasketLine::query()->create([
            'cart_id' => $cart->id, 'weekly_basket_id' => $basket->id, 'name_snapshot' => 'Aud Basket', 'quantity' => 1,
            'selling_price_paise_snapshot' => 40000, 'mrp_paise_snapshot' => 45000, 'components_snapshot' => [],
        ]);
        $priced = app(StorefrontCartPromotionService::class)->priceForUser($user, null);
        $this->assertSame(190000, $priced['merchandise_subtotal_paise']);
        $this->assertSame(40000, $priced['basket_subtotal_paise']);
        $this->assertSame(30000, $priced['deal_discount_paise']);
        $this->assertSame(160000, $priced['merchandise_net_paise']);

        // 120000 deal-adjusted package merchandise + 40000 basket = 160000 >= 130000 unlocks the gift.
        $summary = app(CartService::class)->summarizeForUser($user);
        $this->assertSame(160000, $summary['purchasable_subtotal_paise']);
        $this->assertNotNull(app(CartGiftService::class)->claim($user, $rule->id));
    }

    public function test_refund_allocation_uses_deal_adjusted_net_and_sums_exactly(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$onion, $onionPack] = $this->makeProduct('Aud Refund Onion', 5000);
        [$carrot, $carrotPack] = $this->makeProduct('Aud Refund Carrot', 4000);
        $this->stock($onion);
        $this->stock($carrot);
        $this->makeDeal($onion, 4000);
        app(CartService::class)->add($user, $onion->id, $onionPack->id, 30);
        app(CartService::class)->add($user, $carrot->id, $carrotPack->id, 10);
        $order = $this->place($user, $profile, 'aud-refund', null);

        $items = $order->items;
        $onionItem = $items->firstWhere('product_id', $onion->id);
        $this->assertSame(120000, $onionItem->merchandiseNetPaise());
        $this->assertSame(160000, $order->merchandiseNetPaise());

        $allocations = app(OrderMerchandiseRefundAccounting::class)->autoAllocateMerchandise($items, 16001);
        $this->assertSame(16001, array_sum(array_column($allocations, 'amount_paise')));
        $byItem = collect($allocations)->keyBy('order_item_id');
        // 120000 : 40000 weighting of 160000 -> 12000.75 and 4000.25 -> largest remainder gives the odd paisa to Onion.
        $this->assertSame(12001, $byItem[$onionItem->id]['amount_paise']);
    }

    public function test_paid_order_snapshots_survive_deal_expiry_catalogue_and_campaign_edits(): void
    {
        [$user, $profile] = $this->makeCustomer();
        [$onion, $onionPack] = $this->makeProduct('Aud Hist Onion', 5000);
        $this->stock($onion);
        $campaign = $this->makeDeal($onion, 4000);
        app(CartService::class)->add($user, $onion->id, $onionPack->id, 30);

        $address = $this->makeAddress($profile);
        $order = app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'payment_method' => OrderPaymentMethod::Upi->value,
            'idempotency_key' => 'aud-hist',
        ]);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $before = $this->orderFingerprint($order->id);
        $this->assertSame(120000, $order->payable_amount_paise - $order->delivery_charge_paise);

        Carbon::setTestNow(Carbon::parse('2026-12-15 20:00:00', 'Asia/Kolkata'));
        $onion->forceFill(['selling_price_paise' => 9000, 'actual_price_paise' => 12000])->save();
        $onionPack->forceFill(['selling_price_paise' => 9000, 'actual_price_paise' => 12000])->save();
        $campaign->forceFill(['is_active' => false])->save();
        app(DealCampaignService::class)->sweepGuards();

        $this->assertSame($before, $this->orderFingerprint($order->id));
    }

    // ---------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function orderFingerprint(int $orderId): array
    {
        $order = Order::query()->with('items')->findOrFail($orderId);

        return [
            $order->only(['subtotal_paise', 'discount_paise', 'deal_discount_paise', 'coupon_discount_paise', 'payable_amount_paise']),
            $order->items->map->only(['unit_price_paise', 'regular_unit_price_paise', 'deal_unit_price_paise', 'deal_discount_paise', 'net_line_paise', 'line_subtotal_paise'])->all(),
        ];
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(): array
    {
        $this->sequence++;
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create(['user_id' => $user->id, 'customer_code' => 'CUST-AUD-'.$this->sequence]);

        return [$user, $profile];
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, int $sellPaise): array
    {
        $this->sequence++;
        $category = Category::query()->firstOrCreate(
            ['slug' => 'aud-veg'],
            ['name' => 'Aud Veg', 'is_active' => true, 'display_order' => 1, 'depth' => 0],
        );
        $slug = str($name)->slug()->toString().'-'.$this->sequence;
        $product = Product::create([
            'category_id' => $category->id, 'name' => $name, 'slug' => $slug,
            'sku' => 'AUD-'.strtoupper(substr(md5($slug), 0, 8)), 'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram, 'actual_price_paise' => $sellPaise + 1000,
            'selling_price_paise' => $sellPaise, 'is_active' => true, 'short_description' => $name,
        ]);
        $package = ProductPackage::create([
            'product_id' => $product->id, 'quantity' => 1, 'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellPaise, 'actual_price_paise' => $sellPaise + 1000, 'is_default' => true, 'display_order' => 1,
        ]);

        return [$product, $package];
    }

    private function stock(Product $product): void
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Aud Area'], ['is_active' => true]);
        $store = LocalStore::query()->firstOrCreate(['name' => 'Aud Hub'], [
            'store_code' => 'AUD001', 'contact_person' => 'Lead', 'mobile_number' => '9876500888',
            'email' => 'audhub@naatibasket.test', 'address' => 'Test Rd', 'city_id' => $city->id, 'area_id' => $area->id, 'is_active' => true,
        ]);
        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => $product->id],
            ['quantity_on_hand' => '500.000', 'reserved_quantity' => '0.000', 'is_active' => true],
        );
    }

    private function makeDeal(Product $product, int $dealPaise, $startsAt = null, $endsAt = null): DealCampaign
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);

        return app(DealCampaignService::class)->createCampaign($admin, [
            'title' => 'Deal '.$product->name,
            'starts_at' => ($startsAt ?? now()->subHour())->format('Y-m-d H:i:s'),
            'ends_at' => ($endsAt ?? now()->addHours(6))->format('Y-m-d H:i:s'),
            'products' => [['product_id' => $product->id, 'deal_price_paise' => $dealPaise]],
        ]);
    }

    /**
     * @param  list<int>  $productIds
     */
    private function makePercentCoupon(string $code, int $rateBps, array $productIds): Coupon
    {
        $coupon = Coupon::factory()->create([
            'code' => $code, 'title' => $code.' Title',
            'application_mode' => CouponApplicationMode::Manual,
            'discount_type' => CouponDiscountType::Percentage,
            'discount_value_paise' => null, 'discount_rate_bps' => $rateBps, 'alternative_discount_bps' => null,
            'eligibility_scope' => CouponEligibilityScope::SelectedProducts, 'is_active' => true,
        ]);
        $coupon->products()->sync($productIds);

        return $coupon->fresh(['products', 'categories']);
    }

    private function makeAddress(CustomerProfile $profile): CustomerAddress
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $city->forceFill(['is_active' => true])->save();
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Aud Checkout Area'], ['is_active' => true]);
        $area->forceFill(['is_active' => true])->save();
        $serviceArea = ServiceArea::query()->firstOrCreate(
            ['area_id' => $area->id, 'pincode' => '560333'],
            ['delivery_charge_paise' => 0, 'is_active' => true],
        );

        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id, 'address_type' => AddressType::Home, 'recipient_name' => 'Audit Customer',
            'recipient_mobile' => '+919876540012', 'address_line_1' => '1 Audit Lane', 'city_id' => $city->id, 'area_id' => $area->id,
            'service_area_id' => $serviceArea->id, 'city' => $city->name, 'area' => $area->name, 'pincode' => $serviceArea->pincode,
            'is_default' => true, 'is_active' => true,
        ]);
    }

    private function place(User $user, CustomerProfile $profile, string $key, ?string $coupon): Order
    {
        $address = $this->makeAddress($profile);

        return app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'idempotency_key' => $key,
            'coupon_code' => $coupon,
        ])->load('items');
    }
}
