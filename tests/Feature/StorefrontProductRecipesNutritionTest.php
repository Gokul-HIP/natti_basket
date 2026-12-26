<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\NutritionServingBasis;
use App\Enums\NutritionType;
use App\Enums\RecipeDifficulty;
use App\Enums\RecipeStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Recipes\Form as RecipeForm;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductNutritionFact;
use App\Models\Recipe;
use App\Models\User;
use App\Services\StorefrontCatalogueService;
use Database\Seeders\CatalogDemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontProductRecipesNutritionTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create([
            'parent_id' => null,
            'depth' => 0,
            'name' => 'Leafy Greens',
            'slug' => 'leafy-greens',
            'display_order' => 1,
            'is_active' => true,
        ]);
    }

    private function makeProduct(string $slug, bool $nutritionApproved = true): Product
    {
        return Product::create([
            'category_id' => $this->category->id,
            'sku' => 'TEST-'.strtoupper($slug),
            'name' => 'Fresh Palak',
            'slug' => $slug,
            'short_description' => 'Fresh leafy greens.',
            'description' => 'Tender spinach leaves.',
            'shelf_life' => '3 days',
            'unit_quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Bunch,
            'selling_price_paise' => 2500,
            'actual_price_paise' => 3000,
            'is_active' => true,
            'nutrition_serving_basis' => NutritionServingBasis::Per100G,
            'nutrition_approved' => $nutritionApproved,
        ]);
    }

    public function test_product_detail_exposes_only_published_recipes_and_approved_nutrition(): void
    {
        $product = $this->makeProduct('palak-with-data', true);

        $pub1 = Recipe::create([
            'recipe_code' => 'RCP-PUB-1',
            'title' => 'Palak Dal',
            'slug' => 'palak-dal',
            'thumbnail_path' => null,
            'short_description' => 'Comforting lentil stew.',
            'ingredients' => "1 bunch spinach\n1/2 cup moong dal",
            'preparation_steps' => "1. Rinse spinach.\n2. Simmer with dal.",
            'prep_time_minutes' => 10,
            'cook_time_minutes' => 20,
            'servings' => 3,
            'difficulty' => RecipeDifficulty::Easy,
            'status' => RecipeStatus::Published,
            'published_at' => now(),
        ]);

        $pub2 = Recipe::create([
            'recipe_code' => 'RCP-PUB-2',
            'title' => 'Palak Paneer',
            'slug' => 'palak-paneer',
            'thumbnail_path' => null,
            'short_description' => 'Classic spinach curry.',
            'ingredients' => "2 bunches spinach\n200 g paneer",
            'preparation_steps' => "1. Blanch spinach.\n2. Blend and cook.",
            'prep_time_minutes' => 15,
            'cook_time_minutes' => 25,
            'servings' => 4,
            'difficulty' => RecipeDifficulty::Medium,
            'status' => RecipeStatus::Published,
            'published_at' => now(),
        ]);

        $draft = Recipe::create([
            'recipe_code' => 'RCP-DRF-1',
            'title' => 'Hidden Draft Recipe',
            'slug' => 'hidden-draft-recipe',
            'thumbnail_path' => null,
            'short_description' => 'Should never show.',
            'ingredients' => 'Secret',
            'preparation_steps' => 'Secret',
            'prep_time_minutes' => 5,
            'cook_time_minutes' => 5,
            'servings' => 2,
            'difficulty' => RecipeDifficulty::Easy,
            'status' => RecipeStatus::Draft,
        ]);

        foreach ([$pub1, $pub2, $draft] as $order => $r) {
            DB::table('product_recipe')->insert([
                'product_id' => $product->id,
                'recipe_id' => $r->id,
                'display_order' => $order + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        ProductNutritionFact::create([
            'product_id' => $product->id,
            'nutrition_type' => NutritionType::Calories,
            'value' => '23',
            'unit' => 'kcal',
        ]);
        ProductNutritionFact::create([
            'product_id' => $product->id,
            'nutrition_type' => NutritionType::Protein,
            'value' => '2.9',
            'unit' => 'g',
        ]);

        $service = app(StorefrontCatalogueService::class);
        $loaded = $service->findPublishable('palak-with-data');
        $this->assertNotNull($loaded);
        $this->assertTrue($loaded->relationLoaded('publishedRecipes'));
        $this->assertTrue($loaded->relationLoaded('nutritionFacts'));

        $payload = $service->toDetailPayload($loaded);
        $this->assertCount(2, $payload['recipes']);
        $this->assertSame(['Palak Dal', 'Palak Paneer'], array_column($payload['recipes'], 'name'));
        $this->assertNull($payload['recipes'][0]['image']);
        $this->assertSame(20, $payload['recipes'][0]['cookMinutes']);
        $this->assertSame(3, $payload['recipes'][0]['servings']);
        $this->assertSame('Per 100 g', $payload['nutrition']['basis']);
        $this->assertCount(2, $payload['nutrition']['items']);

        $response = $this->get(route('storefront.product', ['slug' => 'palak-with-data']));
        $response->assertOk()
            ->assertSee('Palak Dal')
            ->assertSee('Palak Paneer')
            ->assertDontSee('Hidden Draft Recipe')
            ->assertSee('Per 100 g')
            ->assertSee('23 kcal')
            ->assertSee('2.9 g');
    }

    public function test_product_without_recipes_or_nutrition_returns_empty_payloads(): void
    {
        $product = $this->makeProduct('palak-empty', false);

        $service = app(StorefrontCatalogueService::class);
        $loaded = $service->findPublishable($product->slug);
        $payload = $service->toDetailPayload($loaded);

        $this->assertSame([], $payload['recipes']);
        $this->assertNull($payload['nutrition']);

        $this->get(route('storefront.product', ['slug' => $product->slug]))->assertOk();
    }

    public function test_product_js_hides_category_from_variety_and_sourced_from_and_renders_placeholders(): void
    {
        $js = file_get_contents(resource_path('storefront/js/pages/product.js'));
        $publicJs = file_get_contents(public_path('storefront/js/pages/product.js'));

        $this->assertSame($js, $publicJs);
        $this->assertStringNotContainsString('product.meta.split(" • ")[0]', $js);
        $this->assertStringNotContainsString('`Sourced from: ${product.farm}`', $js);
        $this->assertStringNotContainsString('recipe-card__placeholder', $js);
        $this->assertStringNotContainsString('recipe-hero--placeholder', $js);
        $this->assertStringNotContainsString('/${escapeHtml(item.unit)}', $js);
        $this->assertStringContainsString(' · ${escapeHtml(unitLabel)}', $js);
        $this->assertStringContainsString('onerror="this.remove();"', $js);
        $this->assertStringContainsString('document.body.style.overflow = "hidden"', $js);
        $this->assertStringContainsString('Recipes with ${escapeHtml(product.name)}', $js);
        $this->assertStringContainsString('Recipes for this product are coming soon.', $js);
        $this->assertStringContainsString('Nutrition information coming soon.', $js);
    }

    public function test_seeded_recipes_edit_pages_load_and_nutrition_follows_verification_state(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(CatalogDemoSeeder::class);

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        // Every seeded recipe's admin edit page returns 200
        $recipes = Recipe::query()->orderBy('id')->get();
        $this->assertSame(120, $recipes->count());
        foreach ($recipes as $recipe) {
            $this->actingAs($admin)
                ->get(route('admin.recipes.edit', $recipe))
                ->assertOk();
        }

        // Verified product shows nutrition & structured recipe payload; Pending product hides nutrition
        $service = app(StorefrontCatalogueService::class);

        $verified = $service->findPublishable('country-tomato');
        $verifiedPayload = $service->toDetailPayload($verified);
        $this->assertNotNull($verifiedPayload['nutrition']);
        $this->assertSame('Per 100 g', $verifiedPayload['nutrition']['basis']);
        $this->assertCount(2, $verifiedPayload['recipes']);
        $this->assertNotEmpty($verifiedPayload['recipes'][0]['ingredients']);
        $this->assertNotEmpty($verifiedPayload['recipes'][0]['steps']);

        $pending = $service->findPublishable('kale');
        $pendingPayload = $service->toDetailPayload($pending);
        $this->assertNull($pendingPayload['nutrition']);
    }

    public function test_recipe_form_mount_handles_legacy_string_ingredients_and_steps(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $recipe = Recipe::create([
            'recipe_code' => 'RCP-LEGACY-1',
            'title' => 'Legacy String Recipe',
            'slug' => 'legacy-string-recipe',
            'short_description' => 'Old string format.',
            'ingredients' => ['placeholder'],
            'preparation_steps' => ['placeholder'],
            'prep_time_minutes' => 5,
            'cook_time_minutes' => 10,
            'servings' => 2,
            'difficulty' => RecipeDifficulty::Easy,
            'status' => RecipeStatus::Published,
        ]);

        // Force raw non-JSON strings directly into the DB column (simulating legacy bad row)
        DB::table('recipes')->where('id', $recipe->id)->update([
            'ingredients' => json_encode("250 g Tomato\n1 tsp Oil"),
            'preparation_steps' => json_encode("1. Chop tomato.\n2. Cook in oil."),
        ]);

        Livewire::actingAs($admin)
            ->test(RecipeForm::class, ['recipe' => $recipe->fresh()])
            ->assertOk()
            ->assertSet('ingredients', [
                ['name' => '250 g Tomato', 'quantity' => '', 'unit' => ''],
                ['name' => '1 tsp Oil', 'quantity' => '', 'unit' => ''],
            ])
            ->assertSet('preparationSteps', [
                '1. Chop tomato.',
                '2. Cook in oil.',
            ]);
    }

    public function test_recipe_image_fallback_order_and_inactive_product_exclusion(): void
    {
        $service = app(StorefrontCatalogueService::class);

        // 1. Recipe with its own image uses it (image_source = 'recipe')
        $productWithImg = $this->makeProduct('palak-with-img');
        ProductImage::create([
            'product_id' => $productWithImg->id,
            'disk' => 'local',
            'path' => 'catalogue/products/current-palak.jpg',
            'original_name' => 'current-palak.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'is_primary' => true,
            'display_order' => 1,
        ]);

        $ownImgRecipe = Recipe::create([
            'recipe_code' => 'RCP-IMG-1',
            'title' => 'Own Image Recipe',
            'slug' => 'own-image-recipe',
            'thumbnail_path' => 'catalogue/recipes/own-thumb.jpg',
            'short_description' => 'Has own thumb.',
            'ingredients' => [['name' => 'Palak', 'quantity' => '1', 'unit' => 'bunch']],
            'preparation_steps' => ['Cook.'],
            'prep_time_minutes' => 5,
            'cook_time_minutes' => 10,
            'servings' => 2,
            'difficulty' => RecipeDifficulty::Easy,
            'status' => RecipeStatus::Published,
        ]);

        // 2. Recipe without image on product with primary image uses current product's primary image
        $fallbackCurrentRecipe = Recipe::create([
            'recipe_code' => 'RCP-IMG-2',
            'title' => 'Current Product Image Recipe',
            'slug' => 'current-product-image-recipe',
            'thumbnail_path' => null,
            'short_description' => 'Uses current product image.',
            'ingredients' => [['name' => 'Palak', 'quantity' => '1', 'unit' => 'bunch']],
            'preparation_steps' => ['Cook.'],
            'prep_time_minutes' => 5,
            'cook_time_minutes' => 10,
            'servings' => 2,
            'difficulty' => RecipeDifficulty::Easy,
            'status' => RecipeStatus::Published,
        ]);

        foreach ([$ownImgRecipe, $fallbackCurrentRecipe] as $order => $r) {
            DB::table('product_recipe')->insert([
                'product_id' => $productWithImg->id,
                'recipe_id' => $r->id,
                'display_order' => $order + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $loadedA = $service->findPublishable($productWithImg->slug);
        $payloadA = $service->toDetailPayload($loadedA);
        $byIdA = collect($payloadA['recipes'])->keyBy('id');

        $this->assertSame('/storefront/catalogue-media/catalogue/recipes/own-thumb.jpg', $byIdA['own-image-recipe']['image']);
        $this->assertSame('recipe', $byIdA['own-image-recipe']['image_source']);
        $this->assertSame('/storefront/catalogue-media/catalogue/products/current-palak.jpg', $byIdA['current-product-image-recipe']['image']);
        $this->assertSame('product', $byIdA['current-product-image-recipe']['image_source']);

        // 3. Recipe with no image, on product with no image, skips inactive linked product and uses active linked product's image
        $productNoImg = $this->makeProduct('palak-no-img');

        $inactiveLinked = $this->makeProduct('inactive-linked');
        $inactiveLinked->update(['is_active' => false]);
        ProductImage::create([
            'product_id' => $inactiveLinked->id,
            'disk' => 'local',
            'path' => 'catalogue/products/inactive-should-not-use.jpg',
            'original_name' => 'inactive.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'is_primary' => true,
            'display_order' => 1,
        ]);

        $activeLinked = $this->makeProduct('active-linked');
        ProductImage::create([
            'product_id' => $activeLinked->id,
            'disk' => 'local',
            'path' => 'catalogue/products/active-linked.jpg',
            'original_name' => 'active.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'is_primary' => true,
            'display_order' => 1,
        ]);

        $otherLinkedRecipe = Recipe::create([
            'recipe_code' => 'RCP-IMG-3',
            'title' => 'Other Linked Image Recipe',
            'slug' => 'other-linked-image-recipe',
            'thumbnail_path' => null,
            'short_description' => 'Uses other active linked product image.',
            'ingredients' => [['name' => 'Palak', 'quantity' => '1', 'unit' => 'bunch']],
            'preparation_steps' => ['Cook.'],
            'prep_time_minutes' => 5,
            'cook_time_minutes' => 10,
            'servings' => 2,
            'difficulty' => RecipeDifficulty::Easy,
            'status' => RecipeStatus::Published,
        ]);

        // 4. No images anywhere -> image is null and page returns 200
        $noImagesRecipe = Recipe::create([
            'recipe_code' => 'RCP-IMG-4',
            'title' => 'No Images Recipe',
            'slug' => 'no-images-recipe',
            'thumbnail_path' => null,
            'short_description' => 'No images anywhere.',
            'ingredients' => [['name' => 'Palak', 'quantity' => '1', 'unit' => 'bunch']],
            'preparation_steps' => ['Cook.'],
            'prep_time_minutes' => 5,
            'cook_time_minutes' => 10,
            'servings' => 2,
            'difficulty' => RecipeDifficulty::Easy,
            'status' => RecipeStatus::Published,
        ]);

        DB::table('product_recipe')->insert([
            ['product_id' => $productNoImg->id, 'recipe_id' => $otherLinkedRecipe->id, 'display_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => $inactiveLinked->id, 'recipe_id' => $otherLinkedRecipe->id, 'display_order' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => $activeLinked->id, 'recipe_id' => $otherLinkedRecipe->id, 'display_order' => 3, 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => $productNoImg->id, 'recipe_id' => $noImagesRecipe->id, 'display_order' => 4, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $loadedB = $service->findPublishable($productNoImg->slug);
        $payloadB = $service->toDetailPayload($loadedB);
        $byIdB = collect($payloadB['recipes'])->keyBy('id');

        $this->assertSame('/storefront/catalogue-media/catalogue/products/active-linked.jpg', $byIdB['other-linked-image-recipe']['image']);
        $this->assertSame('product', $byIdB['other-linked-image-recipe']['image_source']);
        $this->assertNull($byIdB['no-images-recipe']['image']);
        $this->assertNull($byIdB['no-images-recipe']['image_source']);

        $this->get(route('storefront.product', ['slug' => $productNoImg->slug]))->assertOk();
    }

    public function test_recipe_modal_uses_mobile_bottom_sheet_layout_and_mirrors_css(): void
    {
        $js = file_get_contents(resource_path('storefront/js/pages/product.js'));
        $publicJs = file_get_contents(public_path('storefront/js/pages/product.js'));
        $css = file_get_contents(resource_path('storefront/css/shop-pages.css'));
        $publicCss = file_get_contents(public_path('storefront/css/shop-pages.css'));

        $this->assertSame($js, $publicJs);
        $this->assertSame($css, $publicCss);

        // Close button and drag handle sit outside the scrolling inner wrapper so they stay pinned.
        $this->assertStringContainsString('<span class="recipe-modal__handle" aria-hidden="true"></span>', $js);
        $this->assertStringContainsString('<div class="recipe-modal__scroll">', $js);
        $this->assertStringContainsString('recipe-modal__panel--has-media', $js);
        $this->assertLessThan(strpos($js, '<div class="recipe-modal__scroll">'), strpos($js, 'class="recipe-modal__close"'));

        // Bottom-sheet CSS contract.
        $this->assertStringContainsString('display: flex;', $css);
        $this->assertStringContainsString('align-items: flex-end;', $css);
        $this->assertStringContainsString('border-radius: 24px 24px 0 0;', $css);
        $this->assertStringContainsString('max-height: 92dvh;', $css);
        $this->assertStringContainsString('max-height: 92vh;', $css);
        $this->assertStringContainsString('calc(24px + env(safe-area-inset-bottom))', $css);
        $this->assertStringContainsString('@keyframes recipe-sheet-up', $css);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $css);
        $this->assertStringContainsString('scrollbar-width: none;', $css);
        $this->assertStringContainsString('@media (max-width: 399px)', $css);
    }
}
