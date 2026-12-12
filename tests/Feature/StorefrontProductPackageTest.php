<?php

namespace Tests\Feature;

use App\Enums\UnitOfMeasure;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontProductPackageTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_product_details_expose_saved_packages_and_default(): void
    {
        $product = $this->publishableProduct(['shelf_life' => '3–5 days']);
        $default = ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => 0.5,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 2200,
            'actual_price_paise' => 2500,
            'is_default' => true,
            'display_order' => 0,
        ]);
        ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 4500,
            'is_default' => false,
            'display_order' => 1,
        ]);

        $response = $this->get(route('storefront.product', ['id' => $product->slug]));

        $response->assertOk();
        $response->assertSee('"variantsSupported":true', false);
        $response->assertSee('"id":'.$default->id, false);
        $response->assertSee('"label":"0.5 kg"', false);
        $response->assertSee('"price":22', false);
        $response->assertSee('"isDefault":true', false);
        $response->assertSee('"defaultPackId":'.$default->id, false);
        $response->assertSee('"selling_price_paise":2200', false);
        $response->assertSee('"shelfLife":"3–5 days"', false);

        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('data-price-paise="2200"', false)
            ->assertSee('₹22')
            ->assertSee('Available: 0.5 kg, 1 kg', false)
            ->assertSee('data-testid="catalogue-product-sizes-'.$product->slug.'"', false);
    }

    public function test_missing_shelf_life_is_omitted_from_product_payload(): void
    {
        $product = $this->publishableProduct(['shelf_life' => null]);

        $this->get(route('storefront.product', ['id' => $product->slug]))
            ->assertOk()
            ->assertSee('"shelfLife":null', false);
    }

    public function test_legacy_product_without_packages_keeps_single_fallback_pack(): void
    {
        $product = $this->publishableProduct([
            'unit_quantity' => 5,
            'selling_price_paise' => 5000,
            'actual_price_paise' => 6000,
        ]);

        $this->get(route('storefront.product', ['id' => $product->slug]))
            ->assertOk()
            ->assertSee('"variantsSupported":false', false)
            ->assertSee('"id":"legacy"', false)
            ->assertSee('"label":"5 kg"', false)
            ->assertSee('"price":50', false);
    }

    public function test_unpublished_product_with_packages_remains_inaccessible(): void
    {
        $product = $this->publishableProduct(['is_active' => false, 'slug' => 'hidden-pack']);
        ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 4500,
            'is_default' => true,
            'display_order' => 0,
        ]);

        $this->get(route('storefront.product', ['id' => $product->slug]))
            ->assertOk()
            ->assertSee('"notFound":true', false)
            ->assertDontSee('"variantsSupported":true', false);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function publishableProduct(array $overrides = []): Product
    {
        $category = Category::query()->create([
            'name' => 'Pack Cat',
            'slug' => 'pack-cat-'.uniqid(),
            'is_active' => true,
        ]);

        return Product::query()->create(array_merge([
            'category_id' => $category->id,
            'sku' => 'NB-SF-PKG-'.uniqid(),
            'name' => 'Pack Tomato',
            'slug' => 'pack-tomato-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 4500,
            'is_active' => true,
        ], $overrides));
    }
}
