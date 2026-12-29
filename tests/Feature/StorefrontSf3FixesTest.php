<?php

namespace Tests\Feature;

use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\StoreInventory;
use App\Services\StorefrontSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class StorefrontSf3FixesTest extends TestCase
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
            'slug' => 'vegetables-sf3',
            'display_order' => 1,
            'is_active' => true,
        ]);

        $this->leafy = Category::create([
            'parent_id' => null,
            'depth' => 0,
            'name' => 'Leafy Greens',
            'slug' => 'leafy-greens-sf3',
            'display_order' => 2,
            'is_active' => true,
        ]);

        $city = City::query()->create(['name' => 'Bengaluru SF3', 'state' => 'Karnataka', 'is_active' => true]);
        $area = Area::query()->create(['city_id' => $city->id, 'name' => 'Jayanagar SF3', 'is_active' => true]);
        $this->store = LocalStore::query()->create([
            'store_code' => 'SF3HUB',
            'name' => 'SF3 Hub',
            'contact_person' => 'Lead',
            'mobile_number' => '9876500114',
            'email' => 'sf3@naatibasket.test',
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
        float $stock = 5.0,
    ): Product {
        $product = Product::create([
            'category_id' => $category->id,
            'sku' => 'SF3-'.strtoupper($slug),
            'name' => $name,
            'slug' => $slug,
            'short_description' => "{$name} short",
            'unit_quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Bunch,
            'selling_price_paise' => $sellingPaise,
            'actual_price_paise' => $actualPaise,
            'is_active' => true,
            'is_featured' => $featured,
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

    public function test_category_filter_and_all_sort_orders_with_stable_non_overlapping_pages(): void
    {
        $this->makeProduct('Apple Gourd', 'apple-gourd', $this->veg, 3000, 6000, featured: true); // 50% off
        $this->makeProduct('Carrot', 'carrot', $this->veg, 8000, 10000); // 20% off
        $this->makeProduct('Zucchini', 'zucchini', $this->veg, 5000, 5000); // 0% off
        $this->makeProduct('Spinach', 'spinach', $this->leafy, 2000, 2500);

        $vegOnly = $this->getJson('/api/storefront/products?category=vegetables-sf3')->assertOk()->json();
        $this->assertCount(3, $vegOnly['data']);
        $this->assertNotContains('spinach', array_column($vegOnly['data'], 'slug'));

        $nameAsc = $this->getJson('/api/storefront/products?sort=name_asc')->assertOk()->json();
        $this->assertSame(['apple-gourd', 'carrot', 'spinach', 'zucchini'], array_column($nameAsc['data'], 'slug'));

        $nameDesc = $this->getJson('/api/storefront/products?sort=name_desc')->assertOk()->json();
        $this->assertSame(['zucchini', 'spinach', 'carrot', 'apple-gourd'], array_column($nameDesc['data'], 'slug'));

        $priceAsc = $this->getJson('/api/storefront/products?sort=price_asc')->assertOk()->json();
        $this->assertSame(['spinach', 'apple-gourd', 'zucchini', 'carrot'], array_column($priceAsc['data'], 'slug'));

        $priceDesc = $this->getJson('/api/storefront/products?sort=price_desc')->assertOk()->json();
        $this->assertSame(['carrot', 'zucchini', 'apple-gourd', 'spinach'], array_column($priceDesc['data'], 'slug'));

        $discountDesc = $this->getJson('/api/storefront/products?sort=discount_desc')->assertOk()->json();
        $this->assertSame(['apple-gourd', 'carrot', 'spinach', 'zucchini'], array_column($discountDesc['data'], 'slug'));

        // Non-overlapping pagination
        $p1 = $this->getJson('/api/storefront/products?sort=name_desc&per_page=2&page=1')->assertOk()->json();
        $p2 = $this->getJson('/api/storefront/products?sort=name_desc&per_page=2&page=2')->assertOk()->json();
        $this->assertSame([], array_intersect(array_column($p1['data'], 'slug'), array_column($p2['data'], 'slug')));

        // Home renders ?category=...&sort=... server-side and tiles are real links
        $homeHtml = $this->get('/?category=vegetables-sf3&sort=name_desc')->assertOk()->getContent();
        $this->assertStringContainsString('href="/?category=vegetables-sf3#products"', $homeHtml);
        $this->assertStringContainsString('data-testid="catalogue-product-zucchini"', $homeHtml);
        $this->assertStringNotContainsString('data-testid="catalogue-product-spinach"', $homeHtml);
    }

    public function test_fuzzy_search_matches_typo_in_suggest_and_products_api_and_clears_cache_on_save(): void
    {
        $tomato = $this->makeProduct('Tomato', 'tomato-fuzzy', $this->veg, 3500, 4000);
        $this->makeProduct('Onion', 'onion-fuzzy', $this->veg, 4000, 4500);

        // Suggest endpoint: "tomto" -> Tomato
        $suggest = $this->getJson('/api/storefront/search/suggest?q=tomto')->assertOk()->json();
        $this->assertSame(['tomato-fuzzy'], array_column($suggest['data'], 'slug'));
        $this->assertTrue($suggest['fuzzy']);
        $this->assertSame('tomato', $suggest['suggestion']);
        $this->assertTrue(Cache::has(StorefrontSearchService::CACHE_KEY));

        // Products API: "tomto" -> Tomato
        $products = $this->getJson('/api/storefront/products?q=tomto')->assertOk()->json();
        $this->assertSame(['tomato-fuzzy'], array_column($products['data'], 'slug'));
        $this->assertTrue($products['meta']['fuzzy']);

        // Gibberish returns empty
        $none = $this->getJson('/api/storefront/search/suggest?q=zzzzqqqxx')->assertOk()->json();
        $this->assertSame([], $none['data']);

        // Saving a product clears fuzzy cache
        $tomato->update(['name' => 'Naati Tomato']);
        $this->assertFalse(Cache::has(StorefrontSearchService::CACHE_KEY));
    }

    public function test_scroll_reveals_removed_image_parallax_kept_mobile_footer_and_mirrors_match(): void
    {
        $scrollJs = (string) file_get_contents(resource_path('storefront/js/scroll-rise.js'));
        $this->assertStringNotContainsString('cardTiltDeg', $scrollJs);
        $this->assertStringContainsString('storefrontParallaxRefresh', $scrollJs);
        $this->assertStringContainsString('prefers-reduced-motion', $scrollJs);
        $this->assertSame($scrollJs, (string) file_get_contents(public_path('storefront/js/scroll-rise.js')));

        $mScrollJs = (string) file_get_contents(public_path('webview/js/m-scroll-fx.js'));
        $this->assertStringNotContainsString('m-reveal', $mScrollJs);
        $this->assertStringContainsString('data-m-parallax', $mScrollJs);

        $shopCss = (string) file_get_contents(resource_path('storefront/css/shop-pages.css'));
        $this->assertStringContainsString('--fx-image-scale: 1.12;', $shopCss);
        $this->assertStringContainsString('--fx-image-shift: 6;', $shopCss);
        $this->assertStringContainsString('#product-heading:focus:not(:focus-visible)', $shopCss);
        $this->assertStringContainsString('product-card__action-slot', $shopCss);
        $this->assertStringNotContainsString('sf1-fade-in', $shopCss);
        $this->assertSame($shopCss, (string) file_get_contents(public_path('storefront/css/shop-pages.css')));

        $homeJs = (string) file_get_contents(resource_path('storefront/js/pages/home.js'));
        $this->assertStringNotContainsString('setLivewireSort(value)', $homeJs);
        $this->assertStringContainsString('subscribeStore(updateCardActions)', $homeJs);
        $this->assertStringContainsString('data-card-action', $homeJs);
        $this->assertSame($homeJs, (string) file_get_contents(public_path('storefront/js/pages/home.js')));

        $cardJs = (string) file_get_contents(resource_path('storefront/js/product-card.js'));
        $this->assertStringContainsString('data-card-action', $cardJs);
        $this->assertSame($cardJs, (string) file_get_contents(public_path('storefront/js/product-card.js')));

        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="active-category-pill"', $homeHtml);
        $this->assertMatchesRegularExpression('/id="mobile-applied-filters"[^>]*hidden/', $homeHtml);
    }

    public function test_sf5_global_hidden_rule_and_state_driven_empty_state(): void
    {
        $baseCss = (string) file_get_contents(resource_path('storefront/css/base.css'));
        $publicBaseCss = (string) file_get_contents(public_path('storefront/css/base.css'));
        $this->assertSame($baseCss, $publicBaseCss);
        $this->assertMatchesRegularExpression('/\[hidden\]\s*\{\s*display:\s*none\s*!important;\s*\}/', $baseCss);

        // With 0 products and no active filters: empty state visible, friendly no-products message, Clear filters button hidden
        $noProducts = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('No products available right now. Please check back soon.', $noProducts);
        $this->assertMatchesRegularExpression('/data-empty-clear[^>]*hidden/', $noProducts);

        // With products present: empty state and Clear filters button are BOTH hidden
        $this->makeProduct('Beetroot', 'beetroot-sf5', $this->veg, 4000, 5000);
        $withProducts = $this->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="catalogue-empty"[^>]*hidden/', $withProducts);
        $this->assertMatchesRegularExpression('/data-empty-clear[^>]*hidden/', $withProducts);

        // With ?q=zzzz (no matches + active filter): empty state visible, Clear filters button visible, grid hidden
        $noMatch = $this->get('/?q=zzzz')->assertOk()->getContent();
        $this->assertStringContainsString('No products match your filters', $noMatch);
        $this->assertDoesNotMatchRegularExpression('/id="catalogue-empty"[^>]*hidden/', $noMatch);
        $this->assertDoesNotMatchRegularExpression('/data-empty-clear[^>]*hidden/', $noMatch);
        $this->assertMatchesRegularExpression('/id="product-grid"[^>]*hidden/', $noMatch);
    }

    public function test_sf6_mobile_square_images_section_gaps_and_keyed_reconciliation(): void
    {
        $pagesCss = (string) file_get_contents(resource_path('storefront/css/pages.css'));
        $shopCss = (string) file_get_contents(resource_path('storefront/css/shop-pages.css'));
        $homeJs = (string) file_get_contents(resource_path('storefront/js/pages/home.js'));
        $scrollJs = (string) file_get_contents(resource_path('storefront/js/scroll-rise.js'));

        $this->assertStringContainsString('margin-block: 1.25rem;', $pagesCss);
        $this->assertStringContainsString('padding-block: 1.25rem;', $pagesCss);
        $this->assertStringContainsString('aspect-ratio: 1 / 1;', $shopCss);
        $this->assertStringContainsString('var(--fx-py, 0)', $shopCss);
        $this->assertStringContainsString('product-card--enter', $shopCss);
        $this->assertStringContainsString('existingMap', $homeJs);
        $this->assertStringContainsString('insertBefore', $homeJs);
        $this->assertStringContainsString('--fx-py', $scrollJs);

        $this->assertSame($pagesCss, (string) file_get_contents(public_path('storefront/css/pages.css')));
        $this->assertSame($shopCss, (string) file_get_contents(public_path('storefront/css/shop-pages.css')));
        $this->assertSame($homeJs, (string) file_get_contents(public_path('storefront/js/pages/home.js')));
        $this->assertSame($scrollJs, (string) file_get_contents(public_path('storefront/js/scroll-rise.js')));
    }

    public function test_sf7_mobile_filter_bar_dot_pills_sheets_and_unique_ids(): void
    {
        $this->makeProduct('Tomato', 'tomato-sf7', $this->veg, 3500, 4500);

        // No filters: mobile row + both dialog sheets present; dot & pills hidden
        $home = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('mobile-filter-bar', $home);
        $this->assertStringContainsString('id="mobile-catalogue-search"', $home);
        $this->assertStringContainsString('mobile-sort-btn', $home);
        $this->assertStringContainsString('mobile-filter-btn', $home);
        $this->assertMatchesRegularExpression('/id="sf-filter-sheet"[^>]*role="dialog"[^>]*aria-modal="true"[^>]*aria-labelledby="sf-filter-sheet-title"/', $home);
        $this->assertMatchesRegularExpression('/id="sf-sort-sheet"[^>]*role="dialog"[^>]*aria-modal="true"[^>]*aria-labelledby="sf-sort-sheet-title"/', $home);
        $this->assertMatchesRegularExpression('/data-m-filter-dot[^>]*hidden/', $home);
        $this->assertMatchesRegularExpression('/id="mobile-applied-filters"[^>]*hidden/', $home);

        // Unique element IDs across the entire rendered home page
        preg_match_all('/\bid="([^"]+)"/', $home, $idMatches);
        $counts = array_count_values($idMatches[1]);
        $duplicates = array_filter($counts, fn (int $c): bool => $c > 1);
        $this->assertSame([], $duplicates, 'Duplicate element IDs found: '.implode(', ', array_keys($duplicates)));

        // ?filter=under50 -> dot visible, applied pill visible with "Under ₹50"
        $under50 = $this->get('/?filter=under50')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/data-m-filter-dot[^>]*hidden/', $under50);
        $this->assertDoesNotMatchRegularExpression('/id="mobile-applied-filters"[^>]*hidden/', $under50);
        $this->assertStringContainsString('Under ₹50', $under50);

        // ?category=vegetables-sf3 -> dot visible, applied pill visible with "Vegetables"
        $byCategory = $this->get('/?category=vegetables-sf3')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/data-m-filter-dot[^>]*hidden/', $byCategory);
        $this->assertDoesNotMatchRegularExpression('/id="mobile-applied-filters"[^>]*hidden/', $byCategory);
        $this->assertStringContainsString('Vegetables', $byCategory);

        // Search text and sort alone do NOT turn the filter dot on
        $qOnly = $this->get('/?q=tomato')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-m-filter-dot[^>]*hidden/', $qOnly);
        $this->assertMatchesRegularExpression('/id="mobile-applied-filters"[^>]*hidden/', $qOnly);

        $sortOnly = $this->get('/?sort=name_desc')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-m-filter-dot[^>]*hidden/', $sortOnly);
        $this->assertMatchesRegularExpression('/id="mobile-applied-filters"[^>]*hidden/', $sortOnly);

        // CSS media queries and mirror identity
        $shopCss = (string) file_get_contents(resource_path('storefront/css/shop-pages.css'));
        $homeJs = (string) file_get_contents(resource_path('storefront/js/pages/home.js'));

        $this->assertStringContainsString('@media (max-width: 640px)', $shopCss);
        $this->assertStringContainsString('@media (min-width: 641px)', $shopCss);
        $this->assertMatchesRegularExpression('/@media\s*\(min-width:\s*641px\)\s*\{\s*\.mobile-filter-bar\s*\{\s*display:\s*none\s*!important;\s*\}\s*\}/', $shopCss);
        $this->assertStringContainsString('.product-tools', $shopCss);
        $this->assertStringContainsString('.mobile-filter-bar', $shopCss);
        $this->assertSame($shopCss, (string) file_get_contents(public_path('storefront/css/shop-pages.css')));
        $this->assertSame($homeJs, (string) file_get_contents(public_path('storefront/js/pages/home.js')));
    }

    public function test_sf8_desktop_toolbar_popover_first_paint_and_no_old_pill_bar(): void
    {
        $this->makeProduct('Tomato', 'tomato-sf8', $this->veg, 3500, 4500);

        $home = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-testid="desktop-filter-toolbar"', $home);
        $this->assertStringContainsString('id="desktop-catalogue-search"', $home);
        $this->assertStringContainsString('data-testid="desktop-filter-btn"', $home);
        $this->assertMatchesRegularExpression('/data-testid="desktop-filter-btn"[^>]*>/', $home);
        $this->assertMatchesRegularExpression('/aria-haspopup="dialog"[^>]*aria-expanded="false"[^>]*aria-controls="sf-filter-sheet"[^>]*data-testid="desktop-filter-btn"/', $home);
        $this->assertMatchesRegularExpression('/id="sf-filter-sheet"[^>]*role="dialog"[^>]*aria-modal="true"[^>]*aria-labelledby="sf-filter-sheet-title"/', $home);

        // Old tinted inline pill bar container and duplicate category pill are gone
        $this->assertStringNotContainsString('class="product-tools"', $home);
        $this->assertStringNotContainsString('product-tools__chips', $home);
        $this->assertStringNotContainsString('id="active-category-pill"', $home);

        // No filters: desktop dot & shared pills container hidden
        $this->assertMatchesRegularExpression('/data-testid="desktop-filter-dot"[^>]*hidden/', $home);
        $this->assertMatchesRegularExpression('/id="mobile-applied-filters"[^>]*hidden/', $home);

        // Unique IDs across entire home HTML
        preg_match_all('/\bid="([^"]+)"/', $home, $idMatches);
        $counts = array_count_values($idMatches[1]);
        $duplicates = array_filter($counts, fn (int $c): bool => $c > 1);
        $this->assertSame([], $duplicates, 'Duplicate element IDs found: '.implode(', ', array_keys($duplicates)));

        // First paint: ?filter=under50
        $under50 = $this->get('/?filter=under50')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/data-testid="desktop-filter-dot"[^>]*hidden/', $under50);
        $this->assertDoesNotMatchRegularExpression('/id="mobile-applied-filters"[^>]*hidden/', $under50);
        $this->assertStringContainsString('Under ₹50', $under50);

        // First paint: ?category=vegetables-sf3
        $byCat = $this->get('/?category=vegetables-sf3')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/data-testid="desktop-filter-dot"[^>]*hidden/', $byCat);
        $this->assertDoesNotMatchRegularExpression('/id="mobile-applied-filters"[^>]*hidden/', $byCat);
        $this->assertMatchesRegularExpression('/id="product-heading"[^>]*>\s*Vegetables\s*<\/h2>/', $byCat);

        // First paint: ?sort=price_asc
        $sorted = $this->get('/?sort=price_asc')->assertOk()->getContent();
        $this->assertStringContainsString('id="catalogue-sort-value">Price low–high</span>', $sorted);
        $this->assertMatchesRegularExpression('/data-testid="desktop-filter-dot"[^>]*hidden/', $sorted);

        // First paint: ?q=tomato
        $searched = $this->get('/?q=tomato')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="desktop-catalogue-search"[^>]*value="tomato"/', $searched);
        $this->assertMatchesRegularExpression('/data-testid="desktop-filter-dot"[^>]*hidden/', $searched);

        // CSS rules & mirror identity
        $shopCss = (string) file_get_contents(resource_path('storefront/css/shop-pages.css'));
        $homeJs = (string) file_get_contents(resource_path('storefront/js/pages/home.js'));

        $this->assertStringContainsString('.sf-toolbar {', $shopCss);
        $this->assertMatchesRegularExpression('/@media\s*\(max-width:\s*640px\)\s*\{\s*\.sf-toolbar\s*\{\s*display:\s*none\s*!important;\s*\}/', $shopCss);
        $this->assertStringContainsString('.sf-sheet--popover', $shopCss);
        $this->assertSame($shopCss, (string) file_get_contents(public_path('storefront/css/shop-pages.css')));
        $this->assertSame($homeJs, (string) file_get_contents(public_path('storefront/js/pages/home.js')));
    }

    public function test_sf9_popover_follows_scroll_offscreen_closes_and_dead_css_removed(): void
    {
        $homeJs = (string) file_get_contents(resource_path('storefront/js/pages/home.js'));
        $shopCss = (string) file_get_contents(resource_path('storefront/css/shop-pages.css'));
        $pagesCss = (string) file_get_contents(resource_path('storefront/css/pages.css'));

        // Follow-on-scroll and listener cleanup
        $this->assertStringContainsString('function positionSfPopover()', $homeJs);
        $this->assertStringContainsString('window.addEventListener("scroll", scheduleSfPopoverPosition, { capture: true, passive: true })', $homeJs);
        $this->assertStringContainsString('window.removeEventListener("scroll", scheduleSfPopoverPosition, { capture: true })', $homeJs);
        $this->assertStringContainsString('requestAnimationFrame', $homeJs);
        $this->assertStringContainsString('--sf-arrow-x', $homeJs);
        $this->assertStringContainsString('getStickyHeaderBottom()', $homeJs);
        $this->assertStringContainsString('returnFocus: false', $homeJs);

        // Popover height / scroll / arrow variable rules
        $this->assertStringContainsString('max-height: calc(100vh - 16px);', $shopCss);
        $this->assertStringContainsString('var(--sf-arrow-x', $shopCss);
        $this->assertStringContainsString('overflow-y: auto;', $shopCss);

        // Dead .product-tools / .product-tools__chips rules removed from pages.css
        $this->assertStringNotContainsString('.product-tools__chips', $pagesCss);
        $this->assertDoesNotMatchRegularExpression('/^\.product-tools\s*\{/m', $pagesCss);

        // Mirrors match byte-for-byte
        $this->assertSame($homeJs, (string) file_get_contents(public_path('storefront/js/pages/home.js')));
        $this->assertSame($shopCss, (string) file_get_contents(public_path('storefront/css/shop-pages.css')));
        $this->assertSame($pagesCss, (string) file_get_contents(public_path('storefront/css/pages.css')));
    }

    public function test_th1_tap_highlight_touch_action_selection_and_focus_visible(): void
    {
        $baseCss = (string) file_get_contents(resource_path('storefront/css/base.css'));

        // Tap highlight removed globally
        $this->assertStringContainsString('-webkit-tap-highlight-color: transparent;', $baseCss);
        $this->assertMatchesRegularExpression('/html\s*\{[^}]*-webkit-tap-highlight-color:\s*transparent;/s', $baseCss);

        // Interactive controls use touch-action: manipulation and user-select: none, while inputs stay selectable
        $this->assertStringContainsString('touch-action: manipulation;', $baseCss);
        $this->assertStringContainsString('-webkit-touch-callout: none;', $baseCss);
        $this->assertStringContainsString('user-select: text;', $baseCss);
        $this->assertDoesNotMatchRegularExpression('/\bbody\s*\{[^}]*user-select:\s*none/s', $baseCss);

        // Images and SVGs are not draggable/selectable
        $this->assertMatchesRegularExpression('/img,\s*svg\s*\{[^}]*-webkit-user-drag:\s*none;[^}]*user-select:\s*none;/s', $baseCss);

        // Brand-coloured ::selection
        $this->assertMatchesRegularExpression('/::selection\s*\{[^}]*var\(--primary\)/s', $baseCss);

        // Accessible keyboard focus retained; mouse/touch focus hidden
        $this->assertMatchesRegularExpression('/:focus-visible\s*\{[^}]*outline:\s*1px solid var\(--ring\);/s', $baseCss);
        $this->assertMatchesRegularExpression('/:focus:not\(:focus-visible\)\s*\{[^}]*outline:\s*none;/s', $baseCss);

        // Mirror matches byte-for-byte
        $this->assertSame($baseCss, (string) file_get_contents(public_path('storefront/css/base.css')));
    }

    public function test_hd1_search_hooks_header_consistency_and_optimistic_wishlist(): void
    {
        foreach (['/', '/cart'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('site-header__inner', $html);
            foreach ([
                'data-header-search',
                'data-header-search-input',
                'data-header-search-clear',
                'data-header-search-close',
                'data-header-search-open',
                'data-header-search-dropdown',
            ] as $hook) {
                $this->assertStringContainsString($hook, $html, "Missing {$hook} on {$url}");
            }
            // Exactly 1 inline svg inside mobile search button (ignoring Livewire block markers)
            $this->assertMatchesRegularExpression('/header-search__mobile-btn[^>]*>(?:\s|<!--.*?-->)*<svg\b.*?<\/svg>(?:\s|<!--.*?-->)*<\/button>/s', $html);
        }

        $iconsJs = (string) file_get_contents(resource_path('storefront/js/icons.js'));
        $this->assertStringContainsString('el.querySelector("svg")', $iconsJs);
        $this->assertSame($iconsJs, (string) file_get_contents(public_path('storefront/js/icons.js')));

        $layoutCss = (string) file_get_contents(resource_path('storefront/css/layout.css'));
        $this->assertStringContainsString('--header-gutter: 16px;', $layoutCss);
        $this->assertStringContainsString('--header-gutter: 24px;', $layoutCss);
        $this->assertStringContainsString('.site-header__inner', $layoutCss);
        $this->assertStringContainsString('height: 44px;', $layoutCss);
        $this->assertStringContainsString('height: 52px;', $layoutCss);
        $this->assertStringNotContainsString('.site-header--home .header-actions', $layoutCss);
        $this->assertSame($layoutCss, (string) file_get_contents(public_path('storefront/css/layout.css')));

        $wishlistJs = (string) file_get_contents(resource_path('storefront/js/wishlist.js'));
        $this->assertStringContainsString('optimisticSaved', $wishlistJs);
        $this->assertStringContainsString('wishlist:changed', $wishlistJs);
        $this->assertStringContainsString("Couldn't update wishlist", $wishlistJs);
        $this->assertSame($wishlistJs, (string) file_get_contents(public_path('storefront/js/wishlist.js')));

        $homeJs = (string) file_get_contents(resource_path('storefront/js/pages/home.js'));
        $this->assertStringContainsString('function updateCardHearts()', $homeJs);
        $this->assertSame($homeJs, (string) file_get_contents(public_path('storefront/js/pages/home.js')));
    }

    public function test_hd2_ssr_nav_row_uniform_48px_spacing_and_badge_anchoring(): void
    {
        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-testid="header-category-nav"', $homeHtml);
        $this->assertStringContainsString('data-nav="Home"', $homeHtml);
        $this->assertMatchesRegularExpression('/data-nav="Home"[^>]*aria-current="page"/', $homeHtml);
        $this->assertMatchesRegularExpression('/data-wishlist-indicator-host[^>]*hidden/', $homeHtml);

        $offerHtml = $this->get('/?filter=offers')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-nav="Offers"[^>]*aria-current="page"/', $offerHtml);

        $layoutCss = (string) file_get_contents(resource_path('storefront/css/layout.css'));
        $this->assertStringContainsString('justify-content: flex-end;', $layoutCss);
        $this->assertStringContainsString('gap: 2px;', $layoutCss);
        $this->assertStringContainsString('flex: 0 0 36px;', $layoutCss);
        $this->assertStringContainsString('flex: 0 0 32px;', $layoutCss);
        $this->assertStringContainsString('flex: 0 0 40px;', $layoutCss);
        $this->assertStringContainsString('gap: 4px;', $layoutCss);
        $this->assertStringContainsString('.icon-link::after', $layoutCss);
        $this->assertStringContainsString('inset: -3px;', $layoutCss);
        $this->assertStringContainsString('transform: translate(30%, -30%);', $layoutCss);
        $this->assertStringContainsString('min-height: 40px;', $layoutCss);
        $this->assertSame($layoutCss, (string) file_get_contents(public_path('storefront/css/layout.css')));

        $layoutJs = (string) file_get_contents(resource_path('storefront/js/layout.js'));
        $this->assertStringContainsString('fallback.replaceWith(live);', $layoutJs);
        $this->assertSame($layoutJs, (string) file_get_contents(public_path('storefront/js/layout.js')));
    }
}
