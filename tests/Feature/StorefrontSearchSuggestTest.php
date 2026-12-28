<?php

namespace Tests\Feature;

use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\StoreInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class StorefrontSearchSuggestTest extends TestCase
{
    use RefreshDatabase;

    private Category $veg;

    private Category $herbs;

    private LocalStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->veg = Category::create([
            'parent_id' => null,
            'depth' => 0,
            'name' => 'Vegetables',
            'slug' => 'vegetables-sf2',
            'display_order' => 1,
            'is_active' => true,
        ]);

        $this->herbs = Category::create([
            'parent_id' => null,
            'depth' => 0,
            'name' => 'Aromatic Herbs',
            'slug' => 'aromatic-herbs-sf2',
            'display_order' => 2,
            'is_active' => true,
        ]);

        $city = City::query()->create(['name' => 'Bengaluru SF2', 'state' => 'Karnataka', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'Koramangala SF2', 'is_active' => true]);
        $this->store = LocalStore::query()->create([
            'store_code' => 'SF2HUB',
            'name' => 'SF2 Hub',
            'contact_person' => 'Lead',
            'mobile_number' => '9876500113',
            'email' => 'sf2@naatibasket.test',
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
        string $sku,
        ?string $nameKn = null,
        bool $active = true,
        float $stock = 5.0,
    ): Product {
        $product = Product::create([
            'category_id' => $category->id,
            'sku' => $sku,
            'name' => $name,
            'name_kn' => $nameKn,
            'slug' => $slug,
            'short_description' => "{$name} desc",
            'unit_quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Bunch,
            'selling_price_paise' => 4500,
            'actual_price_paise' => 5500,
            'is_active' => $active,
            'is_featured' => false,
        ]);

        if ($stock > 0) {
            StoreInventory::create([
                'local_store_id' => $this->store->id,
                'product_id' => $product->id,
                'quantity_on_hand' => $stock,
                'reserved_quantity' => 0,
                'is_active' => true,
            ]);
        }

        return $product;
    }

    public function test_suggest_endpoint_min_length_matching_ranking_and_published_only(): void
    {
        // Min 2 chars
        $this->getJson('/api/storefront/search/suggest?q=a')
            ->assertOk()
            ->assertJson(['data' => []]);

        // Ranking: starts-with first, then in-stock before out-of-stock
        $this->makeProduct('Green Chilli', 'green-chilli', $this->veg, 'SKU-CH1', stock: 5);
        $this->makeProduct('Chilli Flakes', 'chilli-flakes-oos', $this->veg, 'SKU-CH2', stock: 0);
        $this->makeProduct('Chilli Country', 'chilli-country', $this->veg, 'SKU-CH3', stock: 5);
        $this->makeProduct('Hidden Chilli', 'hidden-chilli', $this->veg, 'SKU-CH4', active: false, stock: 5);
        $this->makeProduct('Fresh Mint', 'fresh-mint', $this->herbs, 'SKU-MINT-99', nameKn: 'ಪುದೀನ', stock: 5);

        $res = $this->getJson('/api/storefront/search/suggest?q=chilli')->assertOk()->json();
        $slugs = array_column($res['data'], 'slug');
        $this->assertSame(['chilli-country', 'chilli-flakes-oos', 'green-chilli'], $slugs);
        $this->assertTrue($res['data'][0]['in_stock']);
        $this->assertFalse($res['data'][1]['in_stock']);
        $this->assertSame('Vegetables', $res['data'][0]['category']);
        $this->assertNotContains('hidden-chilli', $slugs);

        // Kannada name match
        $kn = $this->getJson('/api/storefront/search/suggest?q=ಪುದೀ')->assertOk()->json();
        $this->assertSame(['fresh-mint'], array_column($kn['data'], 'slug'));

        // Category name match
        $cat = $this->getJson('/api/storefront/search/suggest?q=Aromatic')->assertOk()->json();
        $this->assertSame(['fresh-mint'], array_column($cat['data'], 'slug'));

        // SKU match
        $sku = $this->getJson('/api/storefront/search/suggest?q=MINT-99')->assertOk()->json();
        $this->assertSame(['fresh-mint'], array_column($sku['data'], 'slug'));

        // Max 6 results
        for ($i = 1; $i <= 8; $i++) {
            $this->makeProduct("Tomato {$i}", "tomato-{$i}", $this->veg, "SKU-TOM-{$i}");
        }
        $six = $this->getJson('/api/storefront/search/suggest?q=tomato')->assertOk()->json();
        $this->assertCount(6, $six['data']);
    }

    public function test_suggest_escapes_like_wildcards_and_has_throttle_middleware(): void
    {
        $this->makeProduct('Carrot', 'carrot', $this->veg, 'SKU-CAR-1');

        $this->getJson('/api/storefront/search/suggest?q=%%')
            ->assertOk()
            ->assertJson(['data' => []]);
        $this->getJson('/api/storefront/search/suggest?q=__')
            ->assertOk()
            ->assertJson(['data' => []]);

        $route = Route::getRoutes()->getByName('api.storefront.search.suggest');
        $this->assertNotNull($route);
        $this->assertContains('throttle:60,1', $route->gatherMiddleware());
    }

    public function test_home_query_param_renders_filtered_first_page(): void
    {
        $this->makeProduct('Sweet Potato', 'sweet-potato', $this->veg, 'SKU-SP-1');
        $this->makeProduct('Red Onion', 'red-onion', $this->veg, 'SKU-RO-1');

        $html = $this->get('/?q=Sweet')->assertOk()->getContent();
        $this->assertStringContainsString('data-testid="catalogue-product-sweet-potato"', $html);
        $this->assertStringNotContainsString('data-testid="catalogue-product-red-onion"', $html);
    }

    public function test_header_search_hooks_and_mirrors(): void
    {
        $js = (string) file_get_contents(resource_path('storefront/js/header-search.js'));
        $publicJs = (string) file_get_contents(public_path('storefront/js/header-search.js'));
        $this->assertSame($js, $publicJs);

        foreach ([
            'role="combobox"',
            'aria-expanded="false"',
            'aria-controls="header-search-listbox"',
            'role="listbox"',
            'role="option"',
            'aria-activedescendant',
            'type="text"',
            'inputmode="search"',
            'data-header-search-clear',
            'AbortController',
            'cache.has',
            'esc(',
        ] as $needle) {
            $this->assertStringContainsString($needle, $js, "Missing hook: {$needle}");
        }
        $this->assertStringNotContainsString('type="search"', $js);

        $layoutJs = (string) file_get_contents(resource_path('storefront/js/layout.js'));
        $this->assertSame($layoutJs, (string) file_get_contents(public_path('storefront/js/layout.js')));
        $this->assertStringContainsString('mountHeaderSearch', $layoutJs);
    }
}
