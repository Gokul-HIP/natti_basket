<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\Cart as StorefrontCart;
use App\Models\Area;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontCartLineDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_opening_cart_line_loads_product_details_and_preselects_current_package(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-1');
        [$product, $defaultPackage] = $this->makeProduct('Tomato', 'line-tomato', description: 'Farm tomato description');
        $altPackage = $this->addPackage($product, 2, 8000, 9500, false, 2);
        $this->stockProduct($product, '40.000');
        $item = app(CartService::class)->add($customer, $product->id, $altPackage->id, 1);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->assertSeeHtml('data-testid="cart-product-dialog"')
            ->assertSeeHtml('data-testid="cart-product-dialog-name"')
            ->assertSee('Tomato')
            ->assertSee('Farm tomato description')
            ->assertSeeHtml('data-testid="cart-pack-'.$defaultPackage->id.'"')
            ->assertSeeHtml('data-testid="cart-pack-'.$altPackage->id.'"')
            ->assertSet('lineDetailPackageId', $altPackage->id)
            ->assertSee('₹80');
    }

    public function test_selecting_another_package_updates_price_and_adds_separate_line(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-2');
        [$product, $defaultPackage] = $this->makeProduct('Spinach', 'line-spinach');
        $altPackage = $this->addPackage($product, 2, 6500, 8000, false, 2);
        $this->stockProduct($product, '30.000');
        $item = app(CartService::class)->add($customer, $product->id, $defaultPackage->id, 1);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->assertSet('lineDetailPackageId', $defaultPackage->id)
            ->call('selectLinePackage', $altPackage->id)
            ->assertSet('lineDetailPackageId', $altPackage->id)
            ->assertSee('₹65')
            ->call('addLinePackage')
            ->assertDontSeeHtml('data-testid="cart-product-dialog"')
            ->assertSee('Added to your basket.');

        $this->assertSame(2, CartItem::query()->count());
        $this->assertDatabaseHas('cart_items', [
            'product_id' => $product->id,
            'product_package_id' => $defaultPackage->id,
            'quantity' => 1,
        ]);
        $this->assertDatabaseHas('cart_items', [
            'product_id' => $product->id,
            'product_package_id' => $altPackage->id,
            'quantity' => 1,
        ]);
        $this->assertSame(2, app(CartService::class)->totalQuantityForUser($customer));
    }

    public function test_adding_same_package_merges_quantity_without_removing_original_line(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-3');
        [$product, $package] = $this->makeProduct('Onion', 'line-onion');
        $this->stockProduct($product, '25.000');
        $item = app(CartService::class)->add($customer, $product->id, $package->id, 2);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->call('addLinePackage');

        $this->assertSame(1, CartItem::query()->count());
        $this->assertDatabaseHas('cart_items', [
            'id' => $item->id,
            'product_package_id' => $package->id,
            'quantity' => 3,
        ]);
    }

    public function test_out_of_stock_package_cannot_be_selected_or_added(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-4');
        [$product, $defaultPackage] = $this->makeProduct('Carrot', 'line-carrot');
        $heavyPackage = $this->addPackage($product, 5, 15000, 18000, false, 2);
        // Enough for one 1kg pack only.
        $this->stockProduct($product, '1.000');
        $item = app(CartService::class)->add($customer, $product->id, $defaultPackage->id, 1);

        $component = Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->assertSee('Out of stock')
            ->assertSet('lineDetailPackageId', $defaultPackage->id)
            ->call('selectLinePackage', $heavyPackage->id)
            ->assertSet('lineDetailPackageId', $defaultPackage->id);

        $component
            ->set('lineDetailPackageId', $heavyPackage->id)
            ->call('addLinePackage')
            ->assertSee('That package is currently unavailable.');

        $this->assertDatabaseMissing('cart_items', [
            'product_id' => $product->id,
            'product_package_id' => $heavyPackage->id,
        ]);
    }

    public function test_package_from_another_product_cannot_be_added(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-5');
        [$product, $package] = $this->makeProduct('Beans', 'line-beans');
        [$other, $otherPackage] = $this->makeProduct('Peas', 'line-peas');
        $this->stockProduct($product, '20.000');
        $this->stockProduct($other, '20.000');
        $item = app(CartService::class)->add($customer, $product->id, $package->id, 1);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->set('lineDetailPackageId', $otherPackage->id)
            ->call('addLinePackage')
            ->assertSee('That package is currently unavailable.');

        $this->assertDatabaseMissing('cart_items', [
            'product_id' => $product->id,
            'product_package_id' => $otherPackage->id,
        ]);
        $this->assertDatabaseHas('cart_items', [
            'id' => $item->id,
            'quantity' => 1,
        ]);
    }

    public function test_quantity_controls_still_work_while_details_popup_exists(): void
    {
        [$customer] = $this->makeCustomer('CUST-LINE-6');
        [$product, $package] = $this->makeProduct('Coriander', 'line-coriander');
        $this->stockProduct($product, '20.000');
        $item = app(CartService::class)->add($customer, $product->id, $package->id, 1);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->call('closeLineDetail')
            ->call('increase', $item->id)
            ->assertDontSeeHtml('data-testid="cart-product-dialog"');

        $this->assertSame(2, $item->fresh()->quantity);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('decrease', $item->id);

        $this->assertSame(1, $item->fresh()->quantity);
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::create([
            'user_id' => $user->id,
            'customer_code' => $code,
        ]);

        return [$user, $profile];
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, string $slug, string $description = ''): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 'line-detail-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'LD-'.strtoupper(substr(md5($slug), 0, 6)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => 5000,
            'selling_price_paise' => 4500,
            'is_active' => true,
            'short_description' => 'Fresh '.$name,
            'description' => $description !== '' ? $description : 'Fresh '.$name,
        ]);

        $package = $this->addPackage($product, 1, 4500, 5000, true, 1);

        return [$product, $package];
    }

    private function addPackage(
        Product $product,
        int $quantity,
        int $sellingPaise,
        int $actualPaise,
        bool $isDefault,
        int $displayOrder,
    ): ProductPackage {
        return ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellingPaise,
            'actual_price_paise' => $actualPaise,
            'is_default' => $isDefault,
            'display_order' => $displayOrder,
        ]);
    }

    private function stockProduct(Product $product, string $onHand): void
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'Line Detail Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Line Detail Hub'],
            [
                'store_code' => 'LD001',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500111',
                'email' => 'linedetail@naatibasket.test',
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

    public function test_cp1_mobile_bottom_sheet_modal_hooks_css_two_line_names_and_qty_stepper(): void
    {
        [$customer] = $this->makeCustomer('CUST-CP1');
        [$product, $package] = $this->makeProduct('Coriander Leaves', 'cp1-coriander', description: 'Fresh farm coriander leaves packed carefully.');
        $this->stockProduct($product, '20.000');
        $item = app(CartService::class)->add($customer, $product->id, $package->id, 1);

        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->call('openLineDetail', $item->id)
            ->assertSeeHtml('role="dialog"')
            ->assertSeeHtml('aria-modal="true"')
            ->assertSeeHtml('data-testid="cart-product-dialog-close"')
            ->assertSeeHtml('aria-label="Close"')
            ->assertSeeHtml('data-testid="cart-product-dialog-footer"')
            ->assertSeeHtml('data-testid="cart-product-dialog-qty"')
            ->call('incrementLineDetailQty')
            ->assertSet('lineDetailQuantity', 2)
            ->call('decrementLineDetailQty')
            ->assertSet('lineDetailQuantity', 1)
            ->call('incrementLineDetailQty')
            ->call('addLinePackage');

        $this->assertSame(3, app(CartService::class)->totalQuantityForUser($customer));

        $shopCss = (string) file_get_contents(resource_path('storefront/css/shop-pages.css'));
        $this->assertStringContainsString('max-height: 90dvh;', $shopCss);
        $this->assertStringContainsString('overscroll-behavior: contain;', $shopCss);
        $this->assertStringContainsString('position: sticky;', $shopCss);
        $this->assertStringContainsString('safe-area-inset-bottom', $shopCss);
        $this->assertStringContainsString('flex-direction: column;', $shopCss);
        $this->assertMatchesRegularExpression('/\.page-cart\s+\.cart-line__name\s*\{[^}]*-webkit-line-clamp:\s*2;[^}]*overflow-wrap:\s*anywhere;/s', $shopCss);
        $this->assertDoesNotMatchRegularExpression('/\.page-cart\s+\.cart-line__name\s*\{[^}]*text-overflow:\s*ellipsis;/s', $shopCss);
        $this->assertStringContainsString('grid-template-columns: minmax(14rem, 18rem) minmax(0, 1fr);', $shopCss);

        // Mirror identity check
        $this->assertSame($shopCss, (string) file_get_contents(public_path('storefront/css/shop-pages.css')));
    }

    public function test_sh1_instant_client_sheet_line_detail_api_and_drag_to_dismiss(): void
    {
        [$customer] = $this->makeCustomer('CUST-SH1');
        [$product, $package] = $this->makeProduct('Alphonso Mango', 'sh1-mango', description: 'Sweet Ratnagiri mangoes.');
        $this->stockProduct($product, '15.000');
        $item = app(CartService::class)->add($customer, $product->id, $package->id, 1);

        // API endpoint returns compact JSON payload
        $this->getJson("/api/storefront/products/{$product->id}/line-detail")
            ->assertOk()
            ->assertJsonPath('productId', $product->id)
            ->assertJsonPath('name', 'Alphonso Mango')
            ->assertJsonPath('description', 'Sweet Ratnagiri mangoes.')
            ->assertJsonPath('packs.0.id', $package->id)
            ->assertJsonPath('packs.0.inStock', true);

        $this->getJson('/api/storefront/products/999999/line-detail')->assertNotFound();

        // Single Livewire call commits chosen package + quantity
        Livewire::actingAs($customer)
            ->test(StorefrontCart::class)
            ->assertSeeHtml('id="cart-product-sheet"')
            ->assertSeeHtml('wire:ignore')
            ->assertSeeHtml('data-cart-sheet-close')
            ->assertSeeHtml('data-cart-sheet-open')
            ->assertDontSeeHtml('wire:click="openLineDetail('.$item->id.')"')
            ->call('addProductPackage', $product->id, $package->id, 2);

        $this->assertSame(3, app(CartService::class)->totalQuantityForUser($customer));

        // Shared sheet-drag.js helper exists & matches mirror
        $dragJs = (string) file_get_contents(resource_path('storefront/js/sheet-drag.js'));
        $this->assertStringContainsString('setPointerCapture', $dragJs);
        $this->assertStringContainsString('CLOSE_RATIO = 0.35', $dragJs);
        $this->assertStringContainsString('CLOSE_VELOCITY = 0.6', $dragJs);
        $this->assertSame($dragJs, (string) file_get_contents(public_path('storefront/js/sheet-drag.js')));

        $homeJs = (string) file_get_contents(resource_path('storefront/js/pages/home.js'));
        $this->assertStringContainsString('sheet-drag.js', $homeJs);
        $this->assertSame($homeJs, (string) file_get_contents(public_path('storefront/js/pages/home.js')));

        $cartBlade = (string) file_get_contents(resource_path('views/storefrontend/pages/cart.blade.php'));
        $this->assertStringContainsString('/storefront/js/sheet-drag.js', $cartBlade);

        $shopCss = (string) file_get_contents(resource_path('storefront/css/shop-pages.css'));
        $this->assertStringContainsString('touch-action: none;', $shopCss);
        $this->assertStringContainsString('cursor: grab;', $shopCss);
        $this->assertStringContainsString('will-change: transform;', $shopCss);
        $this->assertStringContainsString('240ms cubic-bezier(.2,.8,.2,1)', $shopCss);
        $this->assertStringContainsString('200ms cubic-bezier(.2,.8,.2,1)', $shopCss);
        $this->assertSame($shopCss, (string) file_get_contents(public_path('storefront/css/shop-pages.css')));
    }

    public function test_sh2_state_machine_finish_close_abort_token_and_drag_reset(): void
    {
        $cartBlade = (string) file_get_contents(resource_path('views/storefrontend/pages/cart.blade.php'));
        $dragJs = (string) file_get_contents(resource_path('storefront/js/sheet-drag.js'));

        // Explicit 4-state machine, single finishClose(), abort + request token guard, retry UI, delegation
        $this->assertStringContainsString("let sheetState = 'closed';", $cartBlade);
        $this->assertStringContainsString("const finishClose = (", $cartBlade);
        $this->assertStringContainsString("finishClose({ returnFocus: true, caller: 'drag-dismiss' })", $cartBlade);
        $this->assertStringContainsString('pagehide', $cartBlade);
        $this->assertStringContainsString('AbortController', $cartBlade);
        $this->assertStringContainsString('token !== latestToken', $cartBlade);
        $this->assertStringContainsString('data-cs-error', $cartBlade);
        $this->assertStringContainsString('data-cs-retry', $cartBlade);
        $this->assertStringContainsString('.cart-line__controls, .inline-stepper, .icon-btn', $cartBlade);
        $this->assertStringContainsString('Manual QA checklist (SH2):', $cartBlade);

        // sheet-drag.js exposes reset(), releases pointer capture, no stale click-suppression flag
        $this->assertStringContainsString('function reset()', $dragJs);
        $this->assertStringContainsString('releasePointerCapture', $dragJs);
        $this->assertStringContainsString('destroy.reset = reset;', $dragJs);
        $this->assertStringNotContainsString('justDragged', $dragJs);
        $this->assertSame($dragJs, (string) file_get_contents(public_path('storefront/js/sheet-drag.js')));
    }

    public function test_sh3_cart_sheet_inert_debug_logger_and_batch_endpoint_queries_and_cache(): void
    {
        $cartBlade = (string) file_get_contents(resource_path('views/storefrontend/pages/cart.blade.php'));
        $this->assertStringContainsString("sheet.setAttribute('inert', '')", $cartBlade);
        $this->assertStringContainsString("sheet.style.pointerEvents = 'none'", $cartBlade);
        $this->assertStringContainsString('sheetdebug', $cartBlade);
        $this->assertStringContainsString('elementFromPoint', $cartBlade);
        $this->assertStringContainsString('safeApplyDetailPayload', $cartBlade);
        $this->assertStringContainsString('requestIdleCallback', $cartBlade);
        $this->assertStringContainsString('/api/storefront/products/line-details', $cartBlade);

        // Batch endpoint: shape, headers, query count bounded, and cache invalidation on update
        $products = [];
        for ($i = 1; $i <= 10; $i++) {
            [$p] = $this->makeProduct("Batch Veg {$i}", "batch-veg-{$i}", description: "Desc {$i}");
            $this->stockProduct($p, '20.000');
            $products[] = $p;
        }
        $ids = implode(',', array_map(fn (Product $p): int => $p->id, $products));

        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $res = $this->getJson("/api/storefront/products/line-details?ids={$ids}")
            ->assertOk();
        $this->assertStringContainsString('private', (string) $res->headers->get('Cache-Control'));
        $queryCount = count(\Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();

        $this->assertNotEmpty($res->headers->get('ETag'));
        $this->assertStringContainsString('detail;dur=', (string) $res->headers->get('Server-Timing'));
        $this->assertLessThanOrEqual(12, $queryCount, "Batch endpoint ran too many queries: {$queryCount}");
        $this->assertCount(10, $res->json('data'));

        // Max 24 IDs cap
        $tooMany = implode(',', range(1, 30));
        $capRes = $this->getJson("/api/storefront/products/line-details?ids={$tooMany}")->assertOk();
        $this->assertLessThanOrEqual(24, count($capRes->json('data')));

        // Cache invalidation on product update (updated_at changes)
        $first = $products[0];
        $first->forceFill(['name' => 'Batch Veg 1 Updated', 'updated_at' => now()->addSeconds(5)])->save();
        $updated = $this->getJson("/api/storefront/products/line-details?ids={$first->id}")->assertOk();
        $this->assertSame('Batch Veg 1 Updated', $updated->json("data.{$first->id}.name"));
    }

    public function test_sh3_ssr_header_view_transitions_and_mirrors(): void
    {
        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-ssr-header="1"', $homeHtml);
        $this->assertStringContainsString('data-testid="wishlist-count"', $homeHtml);
        $this->assertStringContainsString('data-testid="cart-count"', $homeHtml);
        $this->assertStringContainsString('data-deliver-link', $homeHtml);
        $this->assertDoesNotMatchRegularExpression('/<header[^>]*wire:init/', $homeHtml);

        $cartHtml = $this->get('/cart')->assertOk()->getContent();
        $this->assertStringContainsString('data-ssr-header="1"', $cartHtml);
        $this->assertStringContainsString('data-testid="cart-count"', $cartHtml);

        $baseCss = (string) file_get_contents(resource_path('storefront/css/base.css'));
        $this->assertStringContainsString('@view-transition', $baseCss);
        $this->assertStringContainsString('view-transition-name: site-header;', $baseCss);
        $this->assertStringContainsString('animation-duration: 120ms;', $baseCss);
        $this->assertSame($baseCss, (string) file_get_contents(public_path('storefront/css/base.css')));

        $layoutCss = (string) file_get_contents(resource_path('storefront/css/layout.css'));
        $this->assertSame($layoutCss, (string) file_get_contents(public_path('storefront/css/layout.css')));

        $layoutJs = (string) file_get_contents(resource_path('storefront/js/layout.js'));
        $this->assertStringContainsString('width="92" height="46" fetchpriority="high"', $layoutJs);
        $this->assertSame($layoutJs, (string) file_get_contents(public_path('storefront/js/layout.js')));
    }

    public function test_sh4_ssr_header_inline_svgs_hydrate_guard_and_logged_out_signin(): void
    {
        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-ssr="1"', $homeHtml);
        $this->assertStringContainsString('data-testid="header-signin"', $homeHtml);
        $this->assertGreaterThanOrEqual(3, preg_match_all('/<header\b.*?<\/header>/s', $homeHtml, $hm) ? substr_count($hm[0][0], '<svg') : 0);
        $this->assertStringContainsString('aria-label="My wishlist"', $homeHtml);
        $this->assertStringContainsString('aria-label="Open basket"', $homeHtml);
        $this->assertStringContainsString('aria-label="Search products"', $homeHtml);

        $cartHtml = $this->get('/cart')->assertOk()->getContent();
        $this->assertStringContainsString('data-ssr="1"', $cartHtml);

        $layoutJs = (string) file_get_contents(resource_path('storefront/js/layout.js'));
        $this->assertStringContainsString('header.dataset.ssr === "1"', $layoutJs);
        $this->assertSame($layoutJs, (string) file_get_contents(public_path('storefront/js/layout.js')));
    }

    public function test_sh5_touch_drag_cancel_pointerup_tap_and_screen_debug_panel(): void
    {
        $dragJs = (string) file_get_contents(resource_path('storefront/js/sheet-drag.js'));
        $this->assertStringContainsString('pointercancel', $dragJs);
        $this->assertStringContainsString('lostpointercapture', $dragJs);
        $this->assertStringContainsString('releasePointerCapture', $dragJs);

        $shopCss = (string) file_get_contents(resource_path('storefront/css/shop-pages.css'));
        $this->assertStringContainsString('.page-cart .cart-product-dialog__head *', $shopCss);
        $this->assertStringContainsString('.sf-sheet:not(.sf-sheet--popover) .sf-sheet__head *', $shopCss);

        $baseCss = (string) file_get_contents(resource_path('storefront/css/base.css'));
        $this->assertStringContainsString('scrollbar-gutter: stable;', $baseCss);
        $this->assertStringContainsString('html.modal-open', $baseCss);

        $cartBlade = (string) file_get_contents(resource_path('views/storefrontend/pages/cart.blade.php'));
        $this->assertStringContainsString('TAP_MOVE_MAX_PX = 10', $cartBlade);
        $this->assertStringContainsString('TAP_DURATION_MAX_MS = 600', $cartBlade);
        $this->assertStringContainsString('TAP_CLICK_DEDUPE_MS = 500', $cartBlade);
        $this->assertStringContainsString("sheetDebugMode === 'screen'", $cartBlade);
        $this->assertStringContainsString('sheet-debug-panel', $cartBlade);
    }

    public function test_av1_storefront_asset_cache_busting_helper_and_html(): void
    {
        $this->assertStringContainsString('?v=', storefront_asset('storefront/css/base.css'));
        $this->assertStringEndsWith('/storefront/css/does-not-exist-xyz.css', storefront_asset('storefront/css/does-not-exist-xyz.css'));
        $this->assertStringNotContainsString('?v=', storefront_asset('storefront/css/does-not-exist-xyz.css'));

        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/storefront\/css\/base\.css\?v=\d+/', $homeHtml);
        $this->assertMatchesRegularExpression('/storefront\/js\/pages\/home\.js\?v=\d+/', $homeHtml);
        $this->assertStringContainsString('window.__ASSET_V', $homeHtml);

        $cartHtml = $this->get('/cart')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/storefront\/css\/shop-pages\.css\?v=\d+/', $cartHtml);
        $this->assertMatchesRegularExpression('/storefront\/js\/pages\/cart\.js\?v=\d+/', $cartHtml);
    }

    public function test_sh6_ghost_click_interceptor_opened_at_guard_and_touch_pointer_window(): void
    {
        $cartBlade = (string) file_get_contents(resource_path('views/storefrontend/pages/cart.blade.php'));

        $this->assertStringContainsString('GHOST_CLICK_WINDOW_MS = 600', $cartBlade);
        $this->assertStringContainsString('GHOST_CLICK_RADIUS_PX = 24', $cartBlade);
        $this->assertStringContainsString('OPEN_CLOSE_GUARD_MS = 400', $cartBlade);
        $this->assertStringContainsString('installGhostClickInterceptor', $cartBlade);
        $this->assertStringContainsString('stopImmediatePropagation', $cartBlade);
        $this->assertStringContainsString("event.pointerType === 'mouse'", $cartBlade);
        $this->assertStringContainsString('ghost-click swallowed', $cartBlade);
        $this->assertStringContainsString('ignored backdrop click (within 400ms of open)', $cartBlade);
        $this->assertStringContainsString('touchUnlockTimer', $cartBlade);
        $this->assertStringContainsString('}, 350);', $cartBlade);
    }

    public function test_sh7_input_modality_focus_rings_and_sheet_focus_handling(): void
    {
        $baseCss = (string) file_get_contents(resource_path('storefront/css/base.css'));
        $this->assertStringContainsString('html[data-input="pointer"] :focus-visible', $baseCss);
        $this->assertStringContainsString('html[data-input="keyboard"] :focus-visible', $baseCss);
        $this->assertSame($baseCss, (string) file_get_contents(public_path('storefront/css/base.css')));

        $layoutBlade = (string) file_get_contents(resource_path('views/storefrontend/layouts/app.blade.php'));
        $this->assertStringContainsString("r.dataset.input='pointer'", $layoutBlade);
        $this->assertStringContainsString("r.dataset.input='keyboard'", $layoutBlade);

        $cartBlade = (string) file_get_contents(resource_path('views/storefrontend/pages/cart.blade.php'));
        $this->assertStringContainsString('isKeyboardInput', $cartBlade);
        $this->assertStringContainsString('preventScroll: true', $cartBlade);
        $this->assertStringContainsString('if (returnFocus && kb) openerToFocus?.focus?.();', $cartBlade);

        $homeJs = (string) file_get_contents(resource_path('storefront/js/pages/home.js'));
        $this->assertStringContainsString('document.documentElement.dataset.input === "keyboard"', $homeJs);
        $this->assertStringContainsString('preventScroll: true', $homeJs);
        $this->assertSame($homeJs, (string) file_get_contents(public_path('storefront/js/pages/home.js')));
    }
}
