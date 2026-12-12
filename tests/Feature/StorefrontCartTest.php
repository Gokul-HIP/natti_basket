<?php

namespace Tests\Feature;

use App\Enums\UnitOfMeasure;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontCartTest extends TestCase
{
    use RefreshDatabase;

    public function test_cart_page_embeds_catalogue_payload_for_line_resolution(): void
    {
        $product = $this->publishableProduct([
            'name' => 'Cart Tomato',
            'slug' => 'cart-tomato',
            'selling_price_paise' => 2200,
            'actual_price_paise' => 2500,
        ]);

        $this->get(route('storefront.cart'))
            ->assertOk()
            ->assertSee('id="naati-catalogue-data"', false)
            ->assertSee('"slug":"cart-tomato"', false)
            ->assertSee('"name":"Cart Tomato"', false)
            ->assertSee('"price":22', false)
            ->assertSee('data-testid="cart-main"', false)
            ->assertSee('storefront/js/pages/cart.js', false);

        $this->assertTrue($product->is_active);
    }

    public function test_cart_page_keeps_legacy_product_payload_for_quantity_math(): void
    {
        $this->publishableProduct([
            'name' => 'Legacy Onion',
            'slug' => 'legacy-onion',
            'unit_quantity' => 5,
            'selling_price_paise' => 5000,
            'actual_price_paise' => 6000,
        ]);

        $this->get(route('storefront.cart'))
            ->assertOk()
            ->assertSee('"name":"Legacy Onion"', false)
            ->assertSee('"price":50', false)
            ->assertSee('"mrp":60', false);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function publishableProduct(array $overrides = []): Product
    {
        $category = Category::query()->create([
            'name' => 'Cart Cat',
            'slug' => 'cart-cat-'.uniqid(),
            'is_active' => true,
        ]);

        return Product::query()->create(array_merge([
            'category_id' => $category->id,
            'sku' => 'NB-CART-'.uniqid(),
            'name' => 'Cart Product',
            'slug' => 'cart-product-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 4500,
            'is_active' => true,
        ], $overrides));
    }
}
