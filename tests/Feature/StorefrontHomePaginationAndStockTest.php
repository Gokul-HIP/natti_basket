<?php

namespace Tests\Feature;

use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\StorefrontCatalogueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StorefrontHomePaginationAndStockTest extends TestCase
{
    use RefreshDatabase;

    private Category $veg;

    private Category $leafy;

    private LocalStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->veg = Category::create([
            'parent_id' => null,
            'depth' => 0,
            'name' => 'Vegetables',
            'slug' => 'vegetables-sf1',
            'display_order' => 1,
            'is_active' => true,
        ]);

        $this->leafy = Category::create([
            'parent_id' => null,
            'depth' => 0,
            'name' => 'Leafy Greens',
            'slug' => 'leafy-greens-sf1',
            'display_order' => 2,
            'is_active' => true,
        ]);

        $city = City::query()->create(['name' => 'Bengaluru SF1', 'state' => 'Karnataka', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'Indiranagar SF1', 'is_active' => true]);
        $this->store = LocalStore::query()->create([
            'store_code' => 'SF1HUB',
            'name' => 'SF1 Hub',
            'contact_person' => 'Lead',
            'mobile_number' => '9876500112',
            'email' => 'sf1@naatibasket.test',
            'address' => 'Hub Rd',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
        ]);
    }

    private function makeProduct(
        string $name,
        string $slug,
        Category $category,
        int $sellingPaise = 4000,
        int $actualPaise = 5000,
        bool $featured = false,
        bool $active = true,
        float $stockQty = 5.0,
    ): Product {
        $product = Product::create([
            'category_id' => $category->id,
            'sku' => 'SF1-'.strtoupper($slug),
            'name' => $name,
            'slug' => $slug,
            'short_description' => "{$name} short desc",
            'description' => "{$name} long desc",
            'unit_quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Bunch,
            'selling_price_paise' => $sellingPaise,
            'actual_price_paise' => $actualPaise,
            'is_active' => $active,
            'is_featured' => $featured,
        ]);

        ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Bunch,
            'selling_price_paise' => $sellingPaise,
            'actual_price_paise' => $actualPaise,
            'is_default' => true,
            'is_active' => true,
            'display_order' => 1,
        ]);

        if ($stockQty > 0) {
            StoreInventory::create([
                'local_store_id' => $this->store->id,
                'product_id' => $product->id,
                'quantity_on_hand' => $stockQty,
                'reserved_quantity' => 0,
                'is_active' => true,
            ]);
        }

        return $product;
    }

    public function test_out_of_stock_payload_partial_pack_fallback_in_stock_first_and_cart_rejection(): void
    {
        $oosFeatured = $this->makeProduct('AAA OOS Featured', 'aaa-oos', $this->veg, 3000, 4000, featured: true, stockQty: 0);
        $this->makeProduct('ZZZ In Stock', 'zzz-in-stock', $this->veg, 6000, 6000, featured: false, stockQty: 5);

        $catalogue = app(StorefrontCatalogueService::class);
        $result = $catalogue->paginateProducts(sort: 'featured');

        // Default Featured sort puts in-stock before out-of-stock even if OOS is featured & alphabetically first
        $this->assertSame(['zzz-in-stock', 'aaa-oos'], array_column($result['data'], 'slug'));
        $this->assertTrue($result['data'][0]['inStock']);
        $this->assertFalse($result['data'][1]['inStock']);
        $this->assertFalse($result['data'][1]['packs'][0]['inStock']);

        // Partial OOS: default 5-unit pack out of stock, 1-unit pack in stock -> selects 1-unit pack
        $partial = $this->makeProduct('Partial Stock', 'partial-stock', $this->veg, 4000, 5000, stockQty: 2);
        $bigPack = ProductPackage::create([
            'product_id' => $partial->id,
            'quantity' => '5.000',
            'unit_of_measure' => UnitOfMeasure::Bunch,
            'selling_price_paise' => 18000,
            'actual_price_paise' => 20000,
            'is_default' => true,
            'is_active' => true,
            'display_order' => 0,
        ]);
        $partial->packages()->where('id', '!=', $bigPack->id)->update(['is_default' => false]);
        $payload = $catalogue->toCardPayload($partial->fresh(['packages', 'storeInventories', 'category', 'primaryImage', 'images']));
        $this->assertTrue($payload['inStock']);
        $this->assertNotSame($bigPack->id, $payload['defaultPackId']);

        // Server rejects adding OOS product to cart
        $user = User::factory()->create();
        $oosPack = $oosFeatured->packages()->first();
        $this->actingAs($user)
            ->postJson(route('storefront.cart.items.store'), [
                'product_id' => $oosFeatured->id,
                'product_package_id' => $oosPack->id,
                'quantity' => 1,
            ])
            ->assertStatus(422);
    }

    public function test_api_pagination_meta_filters_cap_and_published_only(): void
    {
        $this->makeProduct('Tomato', 'tomato', $this->veg, 3000, 5000, featured: true, stockQty: 5);
        $this->makeProduct('Spinach', 'spinach', $this->leafy, 2000, 2000, featured: false, stockQty: 5);
        $this->makeProduct('Broccoli', 'broccoli', $this->veg, 12000, 15000, featured: false, stockQty: 0);
        $this->makeProduct('Hidden Draft', 'hidden-draft', $this->veg, 2000, 3000, active: false, stockQty: 5);

        $default = $this->getJson('/api/storefront/products')->assertOk()->json();
        $this->assertSame(12, $default['meta']['per_page']);
        $this->assertSame(3, $default['meta']['total']);
        $this->assertSame(1, $default['meta']['from']);
        $this->assertSame(3, $default['meta']['to']);
        $this->assertSame(1, $default['meta']['last_page']);
        $this->assertNotContains('hidden-draft', array_column($default['data'], 'slug'));

        $capped = $this->getJson('/api/storefront/products?per_page=100')->assertOk()->json();
        $this->assertSame(48, $capped['meta']['per_page']);

        $leafy = $this->getJson('/api/storefront/products?category=leafy-greens-sf1')->assertOk()->json();
        $this->assertSame(['spinach'], array_column($leafy['data'], 'slug'));

        $offers = $this->getJson('/api/storefront/products?offers=1')->assertOk()->json();
        $this->assertSame(['tomato', 'broccoli'], array_column($offers['data'], 'slug'));

        $inStock = $this->getJson('/api/storefront/products?in_stock=1')->assertOk()->json();
        $this->assertCount(2, $inStock['data']);
        $this->assertNotContains('broccoli', array_column($inStock['data'], 'slug'));
    }

    public function test_api_query_count_is_constant_as_products_grow(): void
    {
        $this->makeProduct('Item 1', 'item-1', $this->veg);
        $this->makeProduct('Item 2', 'item-2', $this->veg);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/storefront/products')->assertOk();
        $smallCount = count(DB::getQueryLog());

        for ($i = 3; $i <= 12; $i++) {
            $this->makeProduct("Item {$i}", "item-{$i}", $this->veg);
        }

        DB::flushQueryLog();
        $this->getJson('/api/storefront/products')->assertOk();
        $largeCount = count(DB::getQueryLog());

        $this->assertSame($smallCount, $largeCount);
    }

    public function test_home_renders_page_two_inline_with_accessible_pagination_and_no_products_route(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $name = sprintf('Harvest %02d', $i);
            $this->makeProduct($name, sprintf('harvest-%02d', $i), $this->veg, 3000, 4000, stockQty: 3);
        }

        // No separate /products route exists
        $this->get('/products')->assertNotFound();

        $html = $this->get('/?page=2')->assertOk()->getContent();
        $this->assertStringContainsString('aria-label="Product pagination"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('Showing 13–15 of 15 products', $html);
        $this->assertStringContainsString('data-testid="catalogue-product-harvest-13"', $html);
        $this->assertStringContainsString('data-testid="catalogue-product-harvest-15"', $html);
        $this->assertStringNotContainsString('data-testid="catalogue-product-harvest-01"', $html);
        $this->assertStringContainsString('href="/?page=2"', $html);
    }

    public function test_storefront_mirrors_oos_hooks_and_spacing_fix(): void
    {
        $wishlistJs = (string) file_get_contents(resource_path('storefront/js/wishlist.js'));
        $cardJs = (string) file_get_contents(resource_path('storefront/js/product-card.js'));
        $productJs = (string) file_get_contents(resource_path('storefront/js/pages/product.js'));
        $homeJs = (string) file_get_contents(resource_path('storefront/js/pages/home.js'));
        $pagesCss = (string) file_get_contents(resource_path('storefront/css/pages.css'));
        $shopCss = (string) file_get_contents(resource_path('storefront/css/shop-pages.css'));

        $this->assertStringNotContainsString("export function isProductInStock() {\n  return true;\n}", $wishlistJs);
        $this->assertStringContainsString('product-card--oos', $cardJs);
        $this->assertStringContainsString('decoding="async"', $cardJs);
        $this->assertStringContainsString('Currently unavailable. Check back soon.', $productJs);
        $this->assertStringContainsString('AbortController', $homeJs);
        $this->assertStringContainsString('existingMap', $homeJs);
        $this->assertStringContainsString('pageCache', $homeJs);
        $this->assertStringContainsString('popstate', $homeJs);
        $this->assertStringContainsString('--cat-text-h: 3.5rem;', $pagesCss);
        $this->assertStringContainsString('#products.section-block', $shopCss);

        $this->assertSame($homeJs, (string) file_get_contents(public_path('storefront/js/pages/home.js')));
        $this->assertSame($cardJs, (string) file_get_contents(public_path('storefront/js/product-card.js')));
        $this->assertSame($productJs, (string) file_get_contents(public_path('storefront/js/pages/product.js')));
        $this->assertSame($pagesCss, (string) file_get_contents(public_path('storefront/css/pages.css')));
        $this->assertSame($shopCss, (string) file_get_contents(public_path('storefront/css/shop-pages.css')));
    }
}
