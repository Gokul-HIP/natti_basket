<?php

namespace Tests\Feature;

use App\Enums\CustomerType;
use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\Home;
use App\Livewire\Storefront\Wishlist as StorefrontWishlist;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\StoreInventory;
use App\Models\User;
use App\Models\WeeklyBasket;
use App\Models\WeeklyBasketItem;
use App\Services\CartService;
use App\Services\WeeklyBasketService;
use App\Services\WishlistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontInstantStepperTest extends TestCase
{
    use RefreshDatabase;

    public function test_wishlist_and_weekly_baskets_render_stepper_for_items_in_cart_and_add_for_others(): void
    {
        $user = $this->makeCustomer('CUST-UI1-1');
        [$inCartProduct, $inCartPkg] = $this->makeProduct('Spinach Fresh', 'spinach-fresh');
        [$notInCartProduct] = $this->makeProduct('Carrot Sweet', 'carrot-sweet');
        [$outOfStockProduct] = $this->makeProduct('Mint Out', 'mint-out', stock: '0.000');

        app(WishlistService::class)->add($user, $inCartProduct);
        app(WishlistService::class)->add($user, $notInCartProduct);
        app(WishlistService::class)->add($user, $outOfStockProduct);

        app(CartService::class)->add($user, $inCartProduct->id, $inCartPkg->id, 2);

        Livewire::actingAs($user)
            ->test(StorefrontWishlist::class)
            ->assertSee('data-cart-action="Spinach Fresh"', false)
            ->assertSee('<div class="product-card__stepper">', false)
            ->assertSee('<span aria-live="polite">2</span>', false)
            ->assertSee('data-cart-action="Carrot Sweet"', false)
            ->assertSee('Out of Stock');

        // Weekly basket in cart vs not in cart on Home
        $basketInCart = WeeklyBasket::query()->create([
            'name' => 'In Cart Basket',
            'selling_price_paise' => 30000,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'is_active' => true,
            'is_published' => true,
        ]);
        WeeklyBasketItem::query()->create([
            'weekly_basket_id' => $basketInCart->id,
            'product_id' => $inCartProduct->id,
            'product_package_id' => $inCartPkg->id,
            'quantity' => 1,
        ]);

        $basketNotInCart = WeeklyBasket::query()->create([
            'name' => 'Fresh Basket',
            'selling_price_paise' => 25000,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'is_active' => true,
            'is_published' => true,
        ]);
        WeeklyBasketItem::query()->create([
            'weekly_basket_id' => $basketNotInCart->id,
            'product_id' => $notInCartProduct->id,
            'product_package_id' => $notInCartProduct->packages()->firstOrFail()->id,
            'quantity' => 1,
        ]);

        app(WeeklyBasketService::class)->addToCart($user, $basketInCart->id, 3);

        Livewire::actingAs($user)
            ->test(Home::class)
            ->assertSee('data-testid="weekly-basket-stepper-'.$basketInCart->id.'"', false)
            ->assertSee('<span aria-live="polite">3</span>', false)
            ->assertSee('data-testid="weekly-basket-add-'.$basketNotInCart->id.'"', false)
            ->assertSee('Add Basket');
    }

    public function test_cart_item_and_basket_endpoints_return_minimal_payload_and_clamp_at_stock(): void
    {
        $user = $this->makeCustomer('CUST-UI1-2');
        [$product, $pkg] = $this->makeProduct('Tomato Clamped', 'tomato-clamped', stock: '2.000');

        // Request 5 when only 2 kg available -> clamped to 2 with limit_message and minimal payload
        $storeResp = $this->actingAs($user)
            ->postJson(route('storefront.cart.items.store'), [
                'product_id' => $product->id,
                'product_package_id' => $pkg->id,
                'quantity' => 5,
            ])
            ->assertCreated()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('item.quantity', 2)
            ->assertJsonPath('item.storefront_key', 'Tomato Clamped')
            ->assertJsonPath('limit_message', 'Only 2 available.')
            ->assertJsonMissingPath('summary')
            ->assertJsonMissingPath('qty_map');

        $itemId = (int) $storeResp->json('item.id');

        $this->actingAs($user)
            ->patchJson(route('storefront.cart.items.update', $itemId), ['quantity' => 1])
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('item.quantity', 1)
            ->assertJsonMissingPath('summary');

        $this->actingAs($user)
            ->deleteJson(route('storefront.cart.items.destroy', $itemId))
            ->assertOk()
            ->assertJsonPath('removed', true)
            ->assertJsonPath('count', 0);

        // Weekly basket endpoints: store, update, destroy, and stock limit rejection
        $basket = WeeklyBasket::query()->create([
            'name' => 'Clamped Basket',
            'selling_price_paise' => 20000,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'is_active' => true,
            'is_published' => true,
        ]);
        WeeklyBasketItem::query()->create([
            'weekly_basket_id' => $basket->id,
            'product_id' => $product->id,
            'product_package_id' => $pkg->id,
            'quantity' => 1,
        ]);

        $basketResp = $this->actingAs($user)
            ->postJson(route('storefront.cart.baskets.store'), [
                'weekly_basket_id' => $basket->id,
                'quantity' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('basket.quantity', 1);

        $lineId = (int) $basketResp->json('basket.id');

        $this->actingAs($user)
            ->patchJson(route('storefront.cart.baskets.update', $lineId), ['quantity' => 2])
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('basket.quantity', 2);

        $this->actingAs($user)
            ->patchJson(route('storefront.cart.baskets.update', $lineId), ['quantity' => 3])
            ->assertStatus(422);

        $this->actingAs($user)
            ->deleteJson(route('storefront.cart.baskets.destroy', $lineId))
            ->assertOk()
            ->assertJsonPath('removed', true)
            ->assertJsonPath('count', 0);
    }

    public function test_add_endpoint_query_count_is_bounded_and_cheaper_than_full_summary(): void
    {
        $user = $this->makeCustomer('CUST-UI1-Q');
        [$product, $pkg] = $this->makeProduct('Fast Spinach', 'fast-spinach', stock: '10.000');

        $this->actingAs($user);

        $afterQueries = 0;
        DB::listen(function () use (&$afterQueries): void {
            $afterQueries++;
        });

        $this->postJson(route('storefront.cart.items.store'), [
            'product_id' => $product->id,
            'product_package_id' => $pkg->id,
            'quantity' => 1,
        ])->assertCreated();

        $measuredAddQueries = $afterQueries;

        // Measure the extra queries that full summarizeForUser() + quantityMapForUser() previously added
        $carts = app(CartService::class);
        $carts->summarizeForUser($user);
        $carts->quantityMapForUser($user);
        $extraOnly = $afterQueries - $measuredAddQueries;

        DB::flushQueryLog();

        $this->assertLessThanOrEqual(28, $measuredAddQueries, "Expected minimal add endpoint to run <= 28 queries, ran {$measuredAddQueries}.");
        $this->assertGreaterThan(10, $extraOnly, 'Minimal response should avoid full cart re-pricing queries.');
    }

    public function test_storefront_js_mirrors_are_identical_and_contain_optimistic_debounce_and_revert_guards(): void
    {
        $resourceDir = base_path('resources/storefront/js');
        $publicDir = base_path('public/storefront/js');

        $files = [
            'cart.js',
            'product-card.js',
            'ui-dialog.js',
            'pages/wishlist.js',
            'pages/home.js',
            'pages/product.js',
        ];

        foreach ($files as $relative) {
            $this->assertSame(
                file_get_contents($resourceDir.'/'.$relative),
                file_get_contents($publicDir.'/'.$relative),
                "JS mirror mismatch for {$relative}",
            );
        }

        $cartJs = file_get_contents($resourceDir.'/cart.js');
        $this->assertStringContainsString('STEPPER_DEBOUNCE_MS = 250', $cartJs);
        $this->assertStringContainsString('productInFlight', $cartJs);
        $this->assertStringContainsString('basketInFlight', $cartJs);
        $this->assertStringContainsString('serverQtyMap', $cartJs);
        $this->assertStringContainsString('showCartToast', $cartJs);

        $cardJs = file_get_contents($resourceDir.'/product-card.js');
        $this->assertStringContainsString('aria-live="polite"', $cardJs);
    }

    private function makeCustomer(string $code): User
    {
        $user = User::factory()->create();
        CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => $code,
            'full_name' => $user->name,
            'mobile_number' => '98765'.random_int(10000, 99999),
            'email' => $user->email,
            'account_status' => 'active',
            'customer_type' => CustomerType::cases()[0],
        ]);

        return $user;
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, string $slug, string $stock = '10.000'): array
    {
        $cat = Category::query()->firstOrCreate(
            ['slug' => 'ui1-veg'],
            ['name' => 'UI1 Veg', 'is_active' => true]
        );
        $product = Product::query()->create([
            'name' => $name,
            'slug' => $slug,
            'sku' => 'SKU-'.strtoupper(substr(md5($slug), 0, 8)),
            'category_id' => $cat->id,
            'unit_label' => '1 kg',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'actual_price_paise' => 6000,
            'selling_price_paise' => 5000,
            'is_active' => true,
            'is_published' => true,
        ]);
        $package = ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'actual_price_paise' => 6000,
            'selling_price_paise' => 5000,
            'is_default' => true,
            'is_active' => true,
        ]);
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'UI1 Area'],
            ['is_active' => true]
        );
        $store = LocalStore::query()->firstOrCreate(
            ['store_code' => 'UI1-HUB'],
            [
                'name' => 'UI1 Hub',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500998',
                'email' => 'ui1hub@naatibasket.test',
                'address' => 'Test Rd',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ]
        );
        StoreInventory::query()->create([
            'local_store_id' => $store->id,
            'product_id' => $product->id,
            'quantity_on_hand' => $stock,
            'reserved_quantity' => '0.000',
            'is_active' => true,
        ]);

        return [$product, $package];
    }
}
