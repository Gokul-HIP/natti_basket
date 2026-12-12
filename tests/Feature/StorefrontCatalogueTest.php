<?php

namespace Tests\Feature;

use App\Enums\UnitOfMeasure;
use App\Livewire\Storefront\Home;
use App\Livewire\Storefront\Product as StorefrontProduct;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\CatalogueMediaService;
use App\Services\StorefrontCatalogueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontCatalogueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(CatalogueMediaService::DISK);
    }

    public function test_guest_home_lists_only_publishable_products_with_database_prices(): void
    {
        $category = $this->makeCategory('Fresh Vegetables', 'fresh-vegetables');
        $published = $this->makeProduct($category, [
            'name' => 'Naati Tomato',
            'slug' => 'naati-tomato',
            'sku' => 'NB-TOM-1',
            'selling_price_paise' => 3800,
            'actual_price_paise' => 4500,
            'is_active' => true,
            'is_featured' => true,
        ]);
        $this->makeProduct($category, [
            'name' => 'Hidden Potato',
            'slug' => 'hidden-potato',
            'sku' => 'NB-POT-1',
            'selling_price_paise' => 2000,
            'actual_price_paise' => 2500,
            'is_active' => false,
        ]);

        $response = $this->get(route('storefront.home'));

        $response->assertOk();
        $response->assertSee('data-testid="catalogue-product-naati-tomato"', false);
        $response->assertSee('Naati Tomato');
        $response->assertSee('data-price-paise="3800"', false);
        $response->assertSee('₹38');
        $response->assertDontSee('Hidden Potato');
        $response->assertDontSee('data-testid="catalogue-product-hidden-potato"', false);
        $response->assertSee('id="naati-catalogue-data"', false);
        $response->assertSee('"slug":"naati-tomato"', false);
        $this->assertTrue($published->is_active);
    }

    public function test_unpublished_and_inactive_category_products_are_excluded_from_listing(): void
    {
        $active = $this->makeCategory('Roots', 'roots');
        $inactive = $this->makeCategory('Dormant', 'dormant', ['is_active' => false]);

        $this->makeProduct($active, [
            'name' => 'Carrot',
            'slug' => 'carrot',
            'sku' => 'NB-CAR-1',
            'selling_price_paise' => 3000,
            'actual_price_paise' => 3500,
        ]);
        $this->makeProduct($inactive, [
            'name' => 'Ghost Bean',
            'slug' => 'ghost-bean',
            'sku' => 'NB-GB-1',
            'selling_price_paise' => 2200,
            'actual_price_paise' => 2500,
        ]);

        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('Carrot')
            ->assertDontSee('Ghost Bean');
    }

    public function test_product_detail_resolves_publishable_slug_and_rejects_unpublished(): void
    {
        $category = $this->makeCategory('Greens', 'greens');
        $published = $this->makeProduct($category, [
            'name' => 'Spinach Bunch',
            'slug' => 'spinach-bunch',
            'sku' => 'NB-SPN-1',
            'selling_price_paise' => 2500,
            'actual_price_paise' => 3000,
            'short_description' => 'Morning-picked spinach',
        ]);
        $unpublished = $this->makeProduct($category, [
            'name' => 'Draft Okra',
            'slug' => 'draft-okra',
            'sku' => 'NB-OKR-1',
            'selling_price_paise' => 4000,
            'actual_price_paise' => 4500,
            'is_active' => false,
        ]);

        $this->get(route('storefront.product', ['id' => $published->slug]))
            ->assertOk()
            ->assertSee('"slug":"spinach-bunch"', false)
            ->assertSee('Morning-picked spinach')
            ->assertSee('"price":25', false)
            ->assertDontSee('data-testid="product-not-found"', false);

        Livewire::withQueryParams(['id' => $published->slug])
            ->test(StorefrontProduct::class)
            ->assertSet('notFound', false)
            ->assertSet('catalogueProduct.slug', 'spinach-bunch');

        $this->get(route('storefront.product', ['id' => $unpublished->slug]))
            ->assertOk()
            ->assertSee('"notFound":true', false);

        Livewire::withQueryParams(['id' => $unpublished->slug])
            ->test(StorefrontProduct::class)
            ->assertSet('notFound', true)
            ->assertSet('catalogueProduct', null);
    }

    public function test_category_filter_includes_descendant_products_only(): void
    {
        $parent = $this->makeCategory('Vegetables', 'vegetables');
        $child = $this->makeCategory('Leafy Greens', 'leafy-greens', [
            'parent_id' => $parent->id,
            'depth' => 1,
        ]);
        $other = $this->makeCategory('Fruits', 'fruits');

        $this->makeProduct($child, [
            'name' => 'Coriander',
            'slug' => 'coriander',
            'sku' => 'NB-COR-1',
            'selling_price_paise' => 1500,
            'actual_price_paise' => 1800,
        ]);
        $this->makeProduct($other, [
            'name' => 'Banana',
            'slug' => 'banana',
            'sku' => 'NB-BAN-1',
            'selling_price_paise' => 6000,
            'actual_price_paise' => 7000,
        ]);

        Livewire::test(Home::class)
            ->call('setFilter', 'category:vegetables')
            ->assertSee('Coriander')
            ->assertDontSee('Banana')
            ->assertSee('data-testid="catalogue-product-coriander"', false);
    }

    public function test_search_and_sort_respect_publishable_boundary(): void
    {
        $category = $this->makeCategory('Kitchen', 'kitchen');
        $this->makeProduct($category, [
            'name' => 'Alpha Beans',
            'slug' => 'alpha-beans',
            'sku' => 'NB-AB-1',
            'selling_price_paise' => 5000,
            'actual_price_paise' => 6000,
        ]);
        $this->makeProduct($category, [
            'name' => 'Zesty Beans',
            'slug' => 'zesty-beans',
            'sku' => 'NB-ZB-1',
            'selling_price_paise' => 2000,
            'actual_price_paise' => 2500,
        ]);
        $this->makeProduct($category, [
            'name' => 'Hidden Beans',
            'slug' => 'hidden-beans',
            'sku' => 'NB-HB-1',
            'selling_price_paise' => 1000,
            'actual_price_paise' => 1500,
            'is_active' => false,
        ]);

        Livewire::test(Home::class)
            ->set('search', 'Beans')
            ->set('sort', 'price_asc')
            ->assertSee('Zesty Beans')
            ->assertSee('Alpha Beans')
            ->assertDontSee('Hidden Beans')
            ->assertSee('data-testid="catalogue-sort"', false)
            ->assertSee('data-sort-option="price_asc"', false)
            ->assertSee('wire:model.live="sort"', false);

        $html = Livewire::test(Home::class)
            ->set('search', 'Beans')
            ->set('sort', 'price_asc')
            ->html();

        $this->assertTrue(
            strpos($html, 'catalogue-product-zesty-beans') < strpos($html, 'catalogue-product-alpha-beans')
        );
    }

    public function test_shop_by_category_lists_roots_with_child_counts_and_nested_product_counts(): void
    {
        $vegetables = $this->makeCategory('Vegetables', 'vegetables', ['display_order' => 1]);
        $tomato = $this->makeCategory('Tomato', 'tomato', [
            'parent_id' => $vegetables->id,
            'depth' => 1,
            'display_order' => 1,
        ]);
        $onion = $this->makeCategory('Onion', 'onion', [
            'parent_id' => $vegetables->id,
            'depth' => 1,
            'display_order' => 2,
        ]);
        $this->makeCategory('Dormant Child', 'dormant-child', [
            'parent_id' => $vegetables->id,
            'depth' => 1,
            'is_active' => false,
            'display_order' => 3,
        ]);
        $this->makeProduct($tomato, [
            'name' => 'Naati Tomato',
            'slug' => 'naati-tomato-card',
            'sku' => 'NB-TOM-CARD',
            'selling_price_paise' => 2200,
            'actual_price_paise' => 2500,
        ]);
        $this->makeProduct($onion, [
            'name' => 'Red Onion',
            'slug' => 'red-onion-card',
            'sku' => 'NB-ON-CARD',
            'selling_price_paise' => 5000,
            'actual_price_paise' => 6000,
        ]);
        $this->makeProduct($onion, [
            'name' => 'Hidden Onion',
            'slug' => 'hidden-onion-card',
            'sku' => 'NB-ON-HIDE',
            'selling_price_paise' => 1000,
            'actual_price_paise' => 1200,
            'is_active' => false,
        ]);

        $vegetables->refresh();
        $this->assertSame(2, $vegetables->children()->active()->count());

        $cards = app(StorefrontCatalogueService::class)->categoryCards(20);
        $vegCard = $cards->firstWhere('slug', 'vegetables');
        $this->assertNotNull($vegCard);
        $this->assertSame(2, $vegCard['count']);
        $this->assertSame('2 sub-categories', $vegCard['countLabel']);
        $this->assertCount(2, $vegCard['children']);

        $response = $this->get(route('storefront.home'));

        $response->assertOk();
        $response->assertSee('data-testid="catalogue-categories"', false);
        $response->assertSee('data-testid="category-card-vegetables"', false);
        $response->assertSee('2 sub-categories');
        $response->assertSee('id="cat-subs-'.$vegetables->id.'"', false);
        $response->assertSee('data-testid="category-card-tomato"', false);
        $response->assertSee('data-testid="category-card-onion"', false);
        $response->assertSee('1 product');
        $response->assertDontSee('Dormant Child');
        $response->assertDontSee('0 varieties');

        $html = $response->getContent();
        $vegPos = strpos($html, 'data-testid="category-card-vegetables"');
        $tomatoPos = strpos($html, 'data-testid="category-card-tomato"');
        $subsPos = strpos($html, 'id="cat-subs-'.$vegetables->id.'"');
        $this->assertNotFalse($vegPos);
        $this->assertNotFalse($tomatoPos);
        $this->assertNotFalse($subsPos);
        $this->assertTrue($vegPos < $subsPos && $subsPos < $tomatoPos);
        $this->assertStringContainsString('--cat-card-h', file_get_contents(resource_path('storefront/css/pages.css')));
        $this->assertStringContainsString('cat-card__text', $html);
    }

    public function test_parent_and_child_category_filters_and_all_chip_reset(): void
    {
        $vegetables = $this->makeCategory('Vegetables', 'vegetables', ['display_order' => 1]);
        $tomato = $this->makeCategory('Tomato', 'tomato', [
            'parent_id' => $vegetables->id,
            'depth' => 1,
            'display_order' => 1,
        ]);
        $onion = $this->makeCategory('Onion', 'onion', [
            'parent_id' => $vegetables->id,
            'depth' => 1,
            'display_order' => 2,
        ]);
        $this->makeCategory('Dormant Child', 'dormant-child', [
            'parent_id' => $vegetables->id,
            'depth' => 1,
            'is_active' => false,
            'display_order' => 3,
        ]);
        $this->makeProduct($tomato, [
            'name' => 'Naati Tomato',
            'slug' => 'naati-tomato-filter',
            'sku' => 'NB-TOM-F',
            'selling_price_paise' => 2200,
            'actual_price_paise' => 2500,
        ]);
        $this->makeProduct($onion, [
            'name' => 'Red Onion',
            'slug' => 'red-onion-filter',
            'sku' => 'NB-ON-F',
            'selling_price_paise' => 5000,
            'actual_price_paise' => 6000,
        ]);
        $this->makeProduct($onion, [
            'name' => 'Ghost Onion',
            'slug' => 'ghost-onion-filter',
            'sku' => 'NB-ON-G',
            'selling_price_paise' => 1000,
            'actual_price_paise' => 1200,
            'is_active' => false,
        ]);
        $this->makeProduct($vegetables, [
            'name' => 'Mixed Veg Direct',
            'slug' => 'mixed-veg-direct',
            'sku' => 'NB-MV-F',
            'selling_price_paise' => 3000,
            'actual_price_paise' => 3500,
        ]);

        $this->assertSame(
            [(int) $vegetables->id, (int) $tomato->id, (int) $onion->id],
            $vegetables->fresh()->descendantIdsIncludingSelf()
        );

        Livewire::test(Home::class)
            ->call('selectMainCategory', 'vegetables')
            ->assertSet('category', 'vegetables')
            ->assertSee('Naati Tomato')
            ->assertSee('Red Onion')
            ->assertSee('Mixed Veg Direct')
            ->assertDontSee('Ghost Onion')
            ->call('selectSubCategory', 'vegetables', 'tomato')
            ->assertSet('category', 'tomato')
            ->assertSee('Naati Tomato')
            ->assertDontSee('Red Onion')
            ->assertDontSee('Mixed Veg Direct')
            ->call('selectSubCategory', 'vegetables', 'tomato')
            ->assertSet('category', 'vegetables')
            ->assertSee('Red Onion')
            ->set('search', 'Onion')
            ->set('filter', 'naati')
            ->call('clearCatalogueFilters')
            ->assertSet('category', '')
            ->assertSet('filter', 'all')
            ->assertSet('search', '')
            ->assertSee('Naati Tomato')
            ->assertSee('Red Onion')
            ->assertSee('Mixed Veg Direct')
            ->assertSeeHtml('data-testid="catalogue-filter-all"')
            ->assertSeeHtml('aria-pressed="true"');
    }

    public function test_product_image_media_route_serves_publishable_images_only(): void
    {
        $category = $this->makeCategory('Media Cat', 'media-cat');
        $published = $this->makeProduct($category, [
            'name' => 'Visible Yam',
            'slug' => 'visible-yam',
            'sku' => 'NB-VY-1',
            'selling_price_paise' => 4200,
            'actual_price_paise' => 5000,
        ]);
        $unpublished = $this->makeProduct($category, [
            'name' => 'Secret Yam',
            'slug' => 'secret-yam',
            'sku' => 'NB-SY-1',
            'selling_price_paise' => 4200,
            'actual_price_paise' => 5000,
            'is_active' => false,
        ]);

        $publicPath = CatalogueMediaService::DIRECTORY_PRODUCTS.'/visible.jpg';
        $privatePath = CatalogueMediaService::DIRECTORY_PRODUCTS.'/secret.jpg';
        Storage::disk(CatalogueMediaService::DISK)->put($publicPath, 'fake-image-bytes');
        Storage::disk(CatalogueMediaService::DISK)->put($privatePath, 'secret-bytes');

        ProductImage::query()->create([
            'product_id' => $published->id,
            'disk' => CatalogueMediaService::DISK,
            'path' => $publicPath,
            'original_name' => 'visible.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 16,
            'is_primary' => true,
            'display_order' => 1,
        ]);
        ProductImage::query()->create([
            'product_id' => $unpublished->id,
            'disk' => CatalogueMediaService::DISK,
            'path' => $privatePath,
            'original_name' => 'secret.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 12,
            'is_primary' => true,
            'display_order' => 1,
        ]);

        $this->get(route('storefront.catalogue.media', ['path' => $publicPath]))
            ->assertOk();

        $this->get(route('storefront.catalogue.media', ['path' => $privatePath]))
            ->assertNotFound();

        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee(route('storefront.catalogue.media', ['path' => $publicPath], false), false);
    }

    public function test_empty_catalogue_and_empty_category_states(): void
    {
        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('data-testid="catalogue-empty"', false)
            ->assertSee('Categories will appear here once the catalogue is published.');

        $emptyCategory = $this->makeCategory('Empty Aisle', 'empty-aisle');

        Livewire::test(Home::class)
            ->call('setFilter', 'category:'.$emptyCategory->slug)
            ->assertSee('No published products match this filter yet.')
            ->assertSeeHtml('data-testid="catalogue-empty"')
            ->assertDontSeeHtml('data-testid="catalogue-product-coriander"');

        $this->get(route('storefront.home', ['category' => $emptyCategory->slug]))
            ->assertOk()
            ->assertSee('No published products match this filter yet.')
            ->assertDontSee('data-testid="catalogue-product-coriander"', false);
    }

    public function test_detail_payload_documents_variants_unsupported_and_single_pack(): void
    {
        $category = $this->makeCategory('Pack Cat', 'pack-cat');
        $product = $this->makeProduct($category, [
            'name' => 'Drumstick',
            'slug' => 'drumstick',
            'sku' => 'NB-DR-1',
            'unit_quantity' => 0.5,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 5500,
            'actual_price_paise' => 6000,
        ]);

        $response = $this->get(route('storefront.product', ['id' => $product->slug]));

        $response->assertOk();
        $response->assertSee('"variantsSupported":false', false);
        $response->assertSee('"label":"0.5 kg"', false);
        $response->assertSee('"price":55', false);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeCategory(string $name, string $slug, array $overrides = []): Category
    {
        return Category::query()->create(array_merge([
            'name' => $name,
            'slug' => $slug,
            'is_active' => true,
            'display_order' => 1,
            'depth' => 0,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeProduct(Category $category, array $overrides): Product
    {
        return Product::query()->create(array_merge([
            'category_id' => $category->id,
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 3000,
            'actual_price_paise' => 3500,
            'is_active' => true,
            'is_featured' => false,
        ], $overrides));
    }
}
