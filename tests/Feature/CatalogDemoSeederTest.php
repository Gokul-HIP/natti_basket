<?php

namespace Tests\Feature;

use App\Models\Agronomist;
use App\Models\Category;
use App\Models\DeliveryPartner;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPackage;
use App\Models\ProductVerification;
use App\Models\Recipe;
use App\Models\StoreInventory;
use Database\Seeders\CatalogDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class CatalogDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_refuses_to_run_in_production(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            $this->expectException(RuntimeException::class);
            $this->app->make(CatalogDemoSeeder::class)->run();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_seeder_is_idempotent_complete_and_storefront_renders_without_images(): void
    {
        $this->seed(CatalogDemoSeeder::class);

        $firstCounts = [
            'categories' => Category::count(),
            'products' => Product::count(),
            'packages' => ProductPackage::count(),
            'recipes' => Recipe::count(),
            'agronomists' => Agronomist::count(),
            'verifications' => ProductVerification::count(),
            'partners' => DeliveryPartner::count(),
        ];

        // Running twice must produce identical counts with no duplicates
        $this->seed(CatalogDemoSeeder::class);

        $secondCounts = [
            'categories' => Category::count(),
            'products' => Product::count(),
            'packages' => ProductPackage::count(),
            'recipes' => Recipe::count(),
            'agronomists' => Agronomist::count(),
            'verifications' => ProductVerification::count(),
            'partners' => DeliveryPartner::count(),
        ];

        $this->assertSame($firstCounts, $secondCounts);
        $this->assertSame(6, $secondCounts['categories']);
        $this->assertSame(60, $secondCounts['products']);
        $this->assertGreaterThanOrEqual(4, $secondCounts['agronomists']);
        $this->assertGreaterThanOrEqual(5, $secondCounts['partners']);
        $this->assertSame(60, $secondCounts['verifications']);
        $this->assertSame(120, $secondCounts['recipes']);
        $this->assertSame(0, ProductImage::count());

        // At least 1 inactive delivery partner
        $this->assertSame(1, DeliveryPartner::where('is_active', false)->count());

        // Every product has category, >=1 variant, shelf life, short & full description, >=1 recipe, verification
        $products = Product::with(['category', 'packages', 'recipes', 'verifications'])->get();
        foreach ($products as $product) {
            $this->assertNotNull($product->category);
            $this->assertGreaterThanOrEqual(1, $product->packages->count(), "Missing variant for {$product->slug}");
            $this->assertNotEmpty($product->shelf_life, "Missing shelf life for {$product->slug}");
            $this->assertNotEmpty($product->short_description, "Missing short description for {$product->slug}");
            $this->assertNotEmpty($product->description, "Missing full description for {$product->slug}");
            $this->assertGreaterThanOrEqual(1, $product->recipes->count(), "Missing recipe for {$product->slug}");
            $this->assertGreaterThanOrEqual(1, $product->verifications->count(), "Missing verification for {$product->slug}");
        }

        // 5 products deliberately out of stock (3 original + 2 new)
        $outOfStockCount = StoreInventory::where('quantity_on_hand', '0.000')->distinct()->count('product_id');
        $this->assertSame(5, $outOfStockCount);

        // Verification states include Verified (56), Pending (3), and Rejected (1)
        $this->assertSame(56, ProductVerification::where('status', 'approved_by_admin')->count());
        $this->assertSame(3, ProductVerification::where('status', 'pending')->count());
        $this->assertSame(1, ProductVerification::where('status', 'rejected_by_admin')->count());

        // Storefront listing and product page return 200 with no images
        $this->get('/')->assertOk();
        $this->get(route('storefront.product', ['slug' => 'country-tomato']))->assertOk();
    }
}
