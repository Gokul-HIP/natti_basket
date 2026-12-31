<?php

namespace Tests\Feature;

use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Enums\WalletTransactionSource;
use App\Models\CartGiftRule;
use App\Models\CustomerAddress;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\User;
use App\Services\CartGiftService;
use App\Services\CartService;
use App\Services\WalletService;
use App\Services\WhatsAppLinkToken;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class WhatsAppMobileCartCheckoutC1Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    private User $customer;

    private CustomerAddress $address;

    private LocalStore $store;

    private Product $product;

    private ProductPackage $package;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $geo = $this->makeGeoAndStore('C1');
        $this->store = $geo['store'];
        $geo['serviceArea']->update(['delivery_charge_paise' => 1000]);

        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876543210', 'Asha Rao');
        $this->customer = $cust['user'];
        $this->customer->assignRole(CustomerRole::Customer->value);
        $this->address = $cust['address'];

        $this->product = $this->makeSubscriptionProduct(
            null,
            'Organic Tomato',
            UnitOfMeasure::Kilogram,
            15000,
            18000,
        );
        $this->package = $this->makeProductPackageForProduct($this->product, '1.000', 15000, 18000);
        $this->makeStoreInventoryForProduct($this->store, $this->product, '50.000');

        $this->token = app(WhatsAppLinkToken::class)->issue($this->customer->mobile_number);
    }

    private function createGiftRule(int $thresholdPaise, string $name = 'Free Coriander'): CartGiftRule
    {
        return CartGiftRule::query()->create([
            'name' => $name,
            'display_name' => $name,
            'threshold_paise' => $thresholdPaise,
            'product_id' => $this->product->id,
            'product_package_id' => $this->package->id,
            'is_active' => true,
            'display_order' => $thresholdPaise,
        ]);
    }

    public function test_m_cart_shows_free_gift_unlocked_and_summary_rows(): void
    {
        $rule1 = $this->createGiftRule(30000, 'Coriander Bunch');
        $rule2 = $this->createGiftRule(60000, 'Mint Bunch');

        // 3 x ₹150 = ₹450 -> rule1 unlocked & claimed, rule2 locked.
        app(CartService::class)->add($this->customer, $this->product->id, $this->package->id, 3);
        app(CartGiftService::class)->claim($this->customer, $rule1->id);

        $response = $this->get(mUrl('cart', $this->token));

        $response->assertOk();
        $response->assertSee('Free Gifts for You', false);
        $response->assertSee('Spend &amp; Unlock', false);
        $response->assertSee('Added to Basket', false);
        $response->assertSee('Unlock at ₹600', false);
        $response->assertSee('data-testid="cart-gift-line-', false);
        $response->assertSee('Order Summary', false);
        $response->assertSee('Items', false);
        $response->assertSee('Subtotal', false);
        $response->assertSee('Delivery Charges', false);
        $response->assertSee('Total Amount', false);
        $response->assertSee('Morning Harvested', false);
        $response->assertSee('Zero Chemical Residue', false);
        $response->assertSee('data-gift-state="claimed"', false);
        $response->assertSee('data-testid="gift-card-'.$rule2->id.'"', false);
    }

    public function test_m_cart_shows_locked_gift_below_threshold(): void
    {
        $rule = $this->createGiftRule(50000, 'Spinach Bunch');
        app(CartService::class)->add($this->customer, $this->product->id, $this->package->id, 1);

        $response = $this->get(mUrl('cart', $this->token));

        $response->assertOk();
        $response->assertSee('data-testid="gift-card-'.$rule->id.'"', false);
        $response->assertSee('data-gift-state="locked"', false);
        $response->assertSee('Unlock at ₹500', false);
    }

    public function test_m_checkout_lists_items_gift_line_and_always_shows_wallet_block(): void
    {
        $rule = $this->createGiftRule(10000, 'Bonus Curry Leaves');
        app(CartService::class)->add($this->customer, $this->product->id, $this->package->id, 2);
        app(CartGiftService::class)->claim($this->customer, $rule->id);

        $response = $this->get(mUrl('checkout', $this->token));

        $response->assertOk();
        $response->assertSee('Order Review', false);
        $response->assertSee('Organic Tomato', false);
        $response->assertSee('Free gift', false);
        $response->assertSee('Wallet balance', false);
        $response->assertSee('₹0', false);
        $response->assertSee('Cashback you earn can be used here', false);
        $response->assertSee('Use wallet balance', false);
        $response->assertSee('Place Order &amp; Pay', false);
        $response->assertSee('Pay with UPI, card, or netbanking via Razorpay', false);
    }

    public function test_m_checkout_summary_endpoint_caps_wallet_deduction_server_side(): void
    {
        app(CartService::class)->add($this->customer, $this->product->id, $this->package->id, 2);
        app(WalletService::class)->credit(
            user: $this->customer,
            amountPaise: 500000,
            source: WalletTransactionSource::AdminAdjustment,
            idempotencyKey: 'test-c1-wallet-cap',
            note: 'Test credit',
        );

        $response = $this->postJson(mUrl('api/checkout/summary', $this->token), [
            'customer_address_id' => $this->address->id,
            'use_wallet' => true,
            'wallet_applied_paise' => 999999, // ignored by server
        ]);

        $response->assertOk();
        $response->assertJsonPath('ok', true);
        $grandTotal = (int) $response->json('grand_total_paise');
        $applied = (int) $response->json('wallet_applied_paise');
        $payable = (int) $response->json('payable_paise');

        $this->assertGreaterThan(0, $grandTotal);
        $this->assertLessThanOrEqual($grandTotal, $applied);
        $this->assertSame($grandTotal - $applied, $payable);
        $this->assertArrayHasKey('wallet_state', $response->json());
        $this->assertArrayHasKey('wallet_hint', $response->json());
    }

    public function test_storefront_checkout_shows_toggle_only_above_five_items(): void
    {
        // Add 3 items: no toggle expected
        for ($i = 1; $i <= 3; $i++) {
            $p = $this->makeSubscriptionProduct(null, "Veggie {$i}", UnitOfMeasure::Kilogram, 10000, 12000);
            $pkg = $this->makeProductPackageForProduct($p, '1.000', 10000, 12000);
            $this->makeStoreInventoryForProduct($this->store, $p, '20.000');
            app(CartService::class)->add($this->customer, $p->id, $pkg->id, 1);
        }

        $resSmall = $this->actingAs($this->customer)->get(route('storefront.checkout'));
        $resSmall->assertOk();
        $resSmall->assertDontSee('class="review-toggle"', false);

        // Add 3 more items (total 6 > 5): toggle expected
        for ($i = 4; $i <= 6; $i++) {
            $p = $this->makeSubscriptionProduct(null, "Veggie {$i}", UnitOfMeasure::Kilogram, 10000, 12000);
            $pkg = $this->makeProductPackageForProduct($p, '1.000', 10000, 12000);
            $this->makeStoreInventoryForProduct($this->store, $p, '20.000');
            app(CartService::class)->add($this->customer, $p->id, $pkg->id, 1);
        }

        $resLarge = $this->actingAs($this->customer)->get(route('storefront.checkout'));
        $resLarge->assertOk();
        $resLarge->assertSee('class="review-toggle"', false);
        $resLarge->assertSee('Show all 6 items', false);
    }

    public function test_shared_free_gifts_panel_renders_track_and_milestones_in_both_modes(): void
    {
        $giftPanel = [
            'message' => 'You unlocked Gift #1! Add ₹150 more for the next gift.',
            'next_threshold_paise' => 60000,
            'gifts' => [
                [
                    'rule_id' => 11,
                    'name' => 'Coriander Bunch',
                    'description' => 'Fresh bunch',
                    'image_url' => '/storefront/assets/images/hero-basket.jpg',
                    'threshold_paise' => 30000,
                    'threshold_rupees' => 300,
                    'remaining_paise' => 0,
                    'state' => 'unlocked',
                    'unlocked' => true,
                    'can_claim' => true,
                    'mrp_paise' => 4000,
                    'selling_price_paise' => 3000,
                ],
                [
                    'rule_id' => 12,
                    'name' => 'Mint Bunch',
                    'description' => 'Aromatic mint',
                    'image_url' => '/storefront/assets/images/hero-basket.jpg',
                    'threshold_paise' => 60000,
                    'threshold_rupees' => 600,
                    'remaining_paise' => 15000,
                    'state' => 'locked',
                    'unlocked' => false,
                    'can_claim' => false,
                    'mrp_paise' => 5000,
                    'selling_price_paise' => 4000,
                ],
            ],
        ];

        foreach (['livewire', 'stateless'] as $mode) {
            $html = Blade::render(
                '<x-free-gifts-panel :gift-panel="$giftPanel" :subtotal-paise="45000" :mode="$mode" />',
                ['giftPanel' => $giftPanel, 'mode' => $mode],
            );

            $this->assertStringContainsString('class="gift-panel"', $html);
            $this->assertStringContainsString('class="gift-track"', $html);
            $this->assertSame(2, substr_count($html, 'class="gift-node '));
            $this->assertStringContainsString('gift-track__rail', $html);
            $this->assertStringContainsString('gift-track__fill', $html);

            if ($mode === 'livewire') {
                $this->assertStringContainsString('wire:click="claimGift(11)"', $html);
            } else {
                $this->assertStringContainsString('data-m-claim-gift', $html);
                $this->assertStringContainsString('data-rule-id="11"', $html);
            }
        }
    }
}
