<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\NutritionServingBasis;
use App\Enums\NutritionType;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Products\Form as ProductForm;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductHighlight;
use App\Models\ProductNutritionFact;
use App\Models\User;
use App\Services\CatalogueMediaService;
use App\Services\StorefrontCatalogueService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontProductHighlightsTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create([
            'parent_id' => null,
            'depth' => 0,
            'name' => 'Vegetables',
            'slug' => 'vegetables-ph1',
            'display_order' => 1,
            'is_active' => true,
            'is_featured' => false,
        ]);
    }

    private function makeProduct(string $slug): Product
    {
        return Product::create([
            'category_id' => $this->category->id,
            'sku' => 'PH1-'.strtoupper($slug),
            'name' => 'Country Tomato',
            'slug' => $slug,
            'short_description' => 'Farm-fresh country tomatoes.',
            'description' => 'Juicy ripe tomatoes.',
            'shelf_life' => '4 days',
            'unit_quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Bunch,
            'selling_price_paise' => 4500,
            'actual_price_paise' => 5500,
            'is_active' => true,
            'is_featured' => false,
        ]);
    }

    public function test_detail_payload_returns_only_active_highlights_in_sort_order_capped_at_six(): void
    {
        $product = $this->makeProduct('tomato-highlights');

        ProductHighlight::create([
            'product_id' => $product->id,
            'title' => 'Third Active',
            'description' => 'Sort order 30.',
            'display_order' => 30,
            'is_active' => true,
            'is_featured' => false,
        ]);
        ProductHighlight::create([
            'product_id' => $product->id,
            'title' => 'Hidden Inactive',
            'description' => 'Must not appear.',
            'display_order' => 5,
            'is_active' => false,
        ]);
        ProductHighlight::create([
            'product_id' => $product->id,
            'title' => 'First Active',
            'description' => 'Sort order 10.',
            'display_order' => 10,
            'is_active' => true,
            'is_featured' => false,
        ]);
        ProductHighlight::create([
            'product_id' => $product->id,
            'title' => 'Second Active',
            'description' => 'Sort order 20.',
            'display_order' => 20,
            'is_active' => true,
            'is_featured' => false,
        ]);

        $payload = app(StorefrontCatalogueService::class)->toDetailPayload($product->fresh(['activeHighlights']));

        $this->assertCount(3, $payload['highlights']);
        $this->assertSame(
            ['First Active', 'Second Active', 'Third Active'],
            array_column($payload['highlights'], 'title'),
        );
        $this->assertSame('Sort order 10.', $payload['highlights'][0]['description']);
        $this->assertSame('Sort order 10.', $payload['highlights'][0]['body']);
        $this->assertNull($payload['highlights'][0]['icon_url']);

        // Add 4 more active highlights to verify max 6 cap
        foreach ([40, 50, 60, 70] as $order) {
            ProductHighlight::create([
                'product_id' => $product->id,
                'title' => "Extra {$order}",
                'description' => "Order {$order}",
                'display_order' => $order,
                'is_active' => true,
            ]);
        }

        $capped = app(StorefrontCatalogueService::class)->toDetailPayload($product->fresh(['activeHighlights']));
        $this->assertCount(6, $capped['highlights']);
        $this->assertSame('Extra 60', $capped['highlights'][5]['title']);
    }

    public function test_product_without_active_highlights_returns_empty_array(): void
    {
        $product = $this->makeProduct('tomato-no-highlights');
        ProductHighlight::create([
            'product_id' => $product->id,
            'title' => 'Inactive Only',
            'description' => 'Should stay hidden.',
            'display_order' => 1,
            'is_active' => false,
        ]);

        $payload = app(StorefrontCatalogueService::class)->toDetailPayload($product->fresh(['activeHighlights']));
        $this->assertSame([], $payload['highlights']);

        $html = $this->get('/product?id='.$product->slug)->assertOk()->getContent();
        $this->assertStringContainsString('"highlights":[]', $html);
    }

    public function test_uploaded_highlight_icon_is_served_on_storefront_and_admin_media_routes(): void
    {
        Storage::fake(CatalogueMediaService::DISK);
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole(AdminRole::SuperAdmin->value);

        $product = $this->makeProduct('tomato-icon');
        $activeFile = UploadedFile::fake()->image('leaf.png', 64, 64);
        $inactiveFile = UploadedFile::fake()->image('hidden.png', 64, 64);
        $activePath = $activeFile->store(CatalogueMediaService::DIRECTORY_HIGHLIGHTS, CatalogueMediaService::DISK);
        $inactivePath = $inactiveFile->store(CatalogueMediaService::DIRECTORY_HIGHLIGHTS, CatalogueMediaService::DISK);

        ProductHighlight::create([
            'product_id' => $product->id,
            'title' => 'Zero Chemical Residue',
            'description' => 'Tested clean harvest.',
            'icon_disk' => CatalogueMediaService::DISK,
            'icon_path' => $activePath,
            'icon_original_name' => 'leaf.png',
            'display_order' => 1,
            'is_active' => true,
            'is_featured' => false,
        ]);

        ProductHighlight::create([
            'product_id' => $product->id,
            'title' => 'Disabled Highlight',
            'description' => 'Hidden icon.',
            'icon_disk' => CatalogueMediaService::DISK,
            'icon_path' => $inactivePath,
            'icon_original_name' => 'hidden.png',
            'display_order' => 2,
            'is_active' => false,
        ]);

        $payload = app(StorefrontCatalogueService::class)->toDetailPayload($product->fresh(['activeHighlights']));
        $iconUrl = $payload['highlights'][0]['icon_url'];

        $this->assertNotNull($iconUrl);
        $this->assertStringStartsWith('/storefront/catalogue-media/', $iconUrl);

        // Active highlight icon is served on storefront (public)
        $this->get($iconUrl)->assertOk();

        // Inactive highlight icon is rejected on storefront (404)
        $inactiveUrl = route('storefront.catalogue.media', ['path' => $inactivePath], false);
        $this->get($inactiveUrl)->assertNotFound();

        // Active highlight icon is served on admin media route
        $adminUrl = route('admin.catalogue.media', ['path' => $activePath], false);
        $this->actingAs($admin)->get($adminUrl)->assertOk();
    }

    public function test_highlight_title_and_description_are_escaped_in_js_and_markup(): void
    {
        $product = $this->makeProduct('tomato-xss');
        ProductHighlight::create([
            'product_id' => $product->id,
            'title' => '<script>alert(1)</script> Fresh',
            'description' => '<img src=x onerror=alert(2)> Clean',
            'display_order' => 1,
            'is_active' => true,
            'is_featured' => false,
        ]);

        $response = $this->get('/product?id='.$product->slug)->assertOk();
        $content = $response->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $content);
        $this->assertStringNotContainsString('<img src=x onerror=alert(2)>', $content);

        $productJs = (string) file_get_contents(resource_path('storefront/js/pages/product.js'));
        $publicProductJs = (string) file_get_contents(public_path('storefront/js/pages/product.js'));
        $this->assertSame($productJs, $publicProductJs);
        $this->assertStringContainsString('escapeHtml(item.title', $productJs);
        $this->assertStringContainsString('escapeHtml(desc)', $productJs);
        $this->assertStringContainsString('product-highlights', $productJs);
        $this->assertStringContainsString('Why You\'ll Love It', $productJs);
        // PH2: no highlights in buy card or Product Details tab; only inside "love" tab
        $this->assertStringNotContainsString('highlightsDetailsHtml', $productJs);
        $this->assertStringNotContainsString('product-details-highlights', $productJs);
        $this->assertStringContainsString('visibleTabs(product)', $productJs);
        $this->assertStringContainsString('id !== "love" || hasHighlights', $productJs);
        $this->assertStringContainsString('product-description-text', $productJs);
        $this->assertStringContainsString('formatDescriptionParagraphs', $productJs);
        $this->assertStringContainsString('aria-expanded', $productJs);
        $this->assertStringContainsString('aria-controls="product-description-text"', $productJs);
    }

    public function test_admin_nutrition_approval_save_rules(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole(AdminRole::SuperAdmin->value);

        $product = $this->makeProduct('kale-nutrition-ph2');
        $product->update([
            'nutrition_serving_basis' => NutritionServingBasis::Per100G,
            'nutrition_approved' => false,
        ]);

        // 1) Ticking Approved with NO nutrition facts shows a validation error
        Livewire::actingAs($admin)
            ->test(ProductForm::class, ['product' => $product])
            ->set('nutrition_approved', true)
            ->call('save')
            ->assertHasErrors(['nutrition_approved']);
        $this->assertFalse($product->fresh()->nutrition_approved);

        // Add two facts (order deliberately unsorted by ASCII to verify order-independent comparison)
        ProductNutritionFact::create([
            'product_id' => $product->id,
            'nutrition_type' => NutritionType::Protein,
            'value' => 4.3,
            'unit' => NutritionType::Protein->unit(),
        ]);
        ProductNutritionFact::create([
            'product_id' => $product->id,
            'nutrition_type' => NutritionType::Calories,
            'value' => 49,
            'unit' => NutritionType::Calories->unit(),
        ]);

        // 2) Ticking Approved WITH unchanged values saves as approved
        Livewire::actingAs($admin)
            ->test(ProductForm::class, ['product' => $product->fresh()])
            ->set('nutrition_approved', true)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue($product->fresh()->nutrition_approved);

        // 3) Re-saving unchanged values (with approval already true) stays approved
        Livewire::actingAs($admin)
            ->test(ProductForm::class, ['product' => $product->fresh()])
            ->set('name', 'Fresh Curly Kale')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue($product->fresh()->nutrition_approved);

        // 4) Changing a nutrition value WITHOUT re-ticking Approved revokes approval and flashes message
        Livewire::actingAs($admin)
            ->test(ProductForm::class, ['product' => $product->fresh()])
            ->set('nutritionFacts.0.value', '50')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSessionHas('warning', 'Nutrition values changed, so approval was reset. Tick Approved to publish.');
        $this->assertFalse($product->fresh()->nutrition_approved);

        // 5) Changing a nutrition value AND ticking Approved in the same save becomes approved
        Livewire::actingAs($admin)
            ->test(ProductForm::class, ['product' => $product->fresh()])
            ->set('nutritionFacts.0.value', '52')
            ->set('nutrition_approved', true)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue($product->fresh()->nutrition_approved);
    }
}
