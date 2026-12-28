<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\NutritionServingBasis;
use App\Enums\NutritionType;
use App\Enums\ProductVerificationStatus;
use App\Enums\RecipeDifficulty;
use App\Enums\RecipeStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Agronomists\Form as AgronomistForm;
use App\Livewire\Admin\Agronomists\Index as AgronomistsIndex;
use App\Livewire\Admin\Products\Form as ProductForm;
use App\Livewire\Admin\ProductVerifications\Index as ProductVerificationsIndex;
use App\Livewire\Admin\Recipes\Form as RecipeForm;
use App\Livewire\Admin\Recipes\Index as RecipesIndex;
use App\Models\AdminAuditLog;
use App\Models\Agronomist;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVerification;
use App\Models\Recipe;
use App\Models\User;
use App\Services\AgronomistService;
use App\Services\ProductService;
use App\Services\ProductVerificationService;
use App\Services\RecipeService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class Phase9ProductExperienceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $orderManager;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);

        $this->orderManager = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->orderManager->assignRole(AdminRole::OrderManager->value);

        $this->category = Category::create([
            'name' => 'Fresh Vegetables',
            'slug' => 'fresh-vegetables',
            'is_active' => true,
        ]);
    }

    public function test_product_highlights_create_edit_reorder_duplicate_and_active_behavior(): void
    {
        // Create product without highlights
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class)
            ->set('name', 'Desi Tomato')
            ->set('sku', 'NB-TOM-1')
            ->set('category_id', (string) $this->category->id)
            ->set('packages.0.selling_price_rupees', '40')
            ->set('packages.0.actual_price_rupees', '50')
            ->set('packages.0.quantity', '1')
            ->set('packages.0.unit_of_measure', UnitOfMeasure::Kilogram->value)
            ->call('save')
            ->assertHasNoErrors();

        $tomato = Product::query()->where('sku', 'NB-TOM-1')->firstOrFail();
        $this->assertCount(0, $tomato->highlights);

        // Edit product: add multiple highlights (one active, one inactive, one with icon)
        $icon = UploadedFile::fake()->image('farm-fresh.png', 120, 120);
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $tomato])
            ->call('addHighlight')
            ->set('highlights.0.title', 'Farm Fresh')
            ->set('highlights.0.description', 'Harvested within 24 hours')
            ->set('highlights.0.is_active', true)
            ->set('highlightIconUploads.0', $icon)
            ->call('addHighlight')
            ->set('highlights.1.title', 'Seasonal Batch')
            ->set('highlights.1.description', 'Winter crop')
            ->set('highlights.1.is_active', false)
            ->call('moveHighlightUp', 1)
            ->call('save')
            ->assertHasNoErrors();

        $tomato->refresh();
        $this->assertCount(2, $tomato->highlights);
        $this->assertSame('Seasonal Batch', $tomato->highlights[0]->title);
        $this->assertSame('Farm Fresh', $tomato->highlights[1]->title);
        $this->assertNotNull($tomato->highlights[1]->icon_path);
        $this->assertCount(1, $tomato->activeHighlights);
        $this->assertSame('Farm Fresh', $tomato->activeHighlights->first()->title);

        // Duplicate highlight title rejected
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $tomato])
            ->call('addHighlight')
            ->set('highlights.2.title', 'Farm Fresh')
            ->call('save')
            ->assertHasErrors(['highlights.2.title']);

        // Remove highlight
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $tomato])
            ->call('removeHighlight', 0)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertCount(1, $tomato->fresh()->highlights);
    }

    public function test_product_nutrition_facts_automatic_units_validation_and_editing(): void
    {
        // Create product without nutrition & nullable serving basis
        $product = app(ProductService::class)->create($this->admin, [
            'name' => 'Organic Carrot',
            'sku' => 'NB-CAR-1',
            'category_id' => $this->category->id,
            'unit_quantity' => 500,
            'unit_of_measure' => UnitOfMeasure::Gram->value,
            'selling_price_paise' => 4500,
            'actual_price_paise' => 5500,
        ]);

        $this->assertNull($product->nutrition_serving_basis);
        $this->assertCount(0, $product->nutritionFacts);

        // Add Calories + Protein + Dietary Fibre + Vitamin A via Livewire form
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $product])
            ->set('nutrition_serving_basis', NutritionServingBasis::Per100G->value)
            ->set('nutrition_source_note', 'USDA FoodData Central')
            ->call('addNutritionFact')
            ->set('nutritionFacts.0.nutrition_type', NutritionType::Calories->value)
            ->set('nutritionFacts.0.value', '41')
            ->call('addNutritionFact')
            ->set('nutritionFacts.1.nutrition_type', NutritionType::Protein->value)
            ->set('nutritionFacts.1.value', '0.93')
            ->call('addNutritionFact')
            ->set('nutritionFacts.2.nutrition_type', NutritionType::VitaminA->value)
            ->set('nutritionFacts.2.value', '835')
            ->call('addNutritionFact') // Empty row should be ignored safely
            ->call('save')
            ->assertHasNoErrors();

        $product->refresh();
        $this->assertSame(NutritionServingBasis::Per100G, $product->nutrition_serving_basis);
        $this->assertCount(3, $product->nutritionFacts);

        $calories = $product->nutritionFacts->firstWhere('nutrition_type', NutritionType::Calories);
        $protein = $product->nutritionFacts->firstWhere('nutrition_type', NutritionType::Protein);
        $vitA = $product->nutritionFacts->firstWhere('nutrition_type', NutritionType::VitaminA);

        $this->assertSame('kcal', $calories->unit);
        $this->assertSame('41', $calories->formattedValue());
        $this->assertSame('g', $protein->unit);
        $this->assertSame('0.93', $protein->formattedValue());
        $this->assertSame('mcg', $vitA->unit);

        // Reject duplicate nutrition type and negative values
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $product])
            ->call('addNutritionFact')
            ->set('nutritionFacts.3.nutrition_type', NutritionType::Calories->value)
            ->set('nutritionFacts.3.value', '50')
            ->call('save')
            ->assertHasErrors(['nutritionFacts.3.nutrition_type']);

        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $product])
            ->set('nutritionFacts.0.value', '-5')
            ->call('save')
            ->assertHasErrors(['nutritionFacts.0.value']);

        // Remove nutrition fact without deleting product
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $product])
            ->call('removeNutritionFact', 2)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertCount(2, $product->fresh()->nutritionFacts);
    }

    public function test_agronomist_management_and_product_verification_workflow(): void
    {
        $product = app(ProductService::class)->create($this->admin, [
            'name' => 'Organic Spinach',
            'sku' => 'NB-SPN-1',
            'category_id' => $this->category->id,
            'unit_quantity' => 250,
            'unit_of_measure' => UnitOfMeasure::Gram->value,
            'selling_price_paise' => 3000,
            'actual_price_paise' => 3500,
        ]);

        // Create agronomist with photo via Livewire
        $photo = UploadedFile::fake()->image('agronomist.jpg', 200, 200);
        Livewire::actingAs($this->admin)
            ->test(AgronomistForm::class)
            ->set('name', 'Dr. Kavitha Rao')
            ->set('qualification', 'Ph.D. Agronomy')
            ->set('credentials', 'ICAR Certified')
            ->set('short_bio', '15 years in organic crop verification.')
            ->set('photoUpload', $photo)
            ->call('save')
            ->assertHasNoErrors();

        $agronomist = Agronomist::query()->firstOrFail();
        $this->assertNotNull($agronomist->photo_path);
        $this->assertTrue($agronomist->is_active);

        // Create portal account so agronomist is eligible for two-stage assignment
        $portalResult = app(AgronomistService::class)->createPortalAccount(
            $this->admin,
            $agronomist,
            'kavitha.agronomist@naatibasket.test',
            'Password@1234',
        );
        $agronomistUser = $portalResult['agronomist']->user;

        // Assign product to agronomist -> Assigned does NOT qualify for customer display
        Livewire::actingAs($this->admin)
            ->test(ProductVerificationsIndex::class)
            ->call('openAssignModal', $product->id)
            ->set('assignAgronomistId', (string) $agronomist->id)
            ->set('assignmentInstructions', 'Check organic certification')
            ->call('assignProduct')
            ->assertHasNoErrors()
            ->assertDispatched('naati-toast', type: 'success', title: 'Product Assigned');

        $assigned = ProductVerification::query()->where('product_id', $product->id)->where('is_current', true)->firstOrFail();
        $this->assertSame(ProductVerificationStatus::Assigned, $assigned->status);
        $this->assertFalse($assigned->isQualifiedForCustomerDisplay());
        $this->assertNull($product->fresh()->qualifiedAgronomistVerification());

        // Agronomist submits Verified -> SubmittedVerified still does NOT qualify until Admin approves
        $verService = app(ProductVerificationService::class);
        $submitted = $verService->submitAgronomistDecision(
            $agronomistUser,
            $assigned,
            'verified',
            'Soil & pesticide residue clear',
        );
        $this->assertSame(ProductVerificationStatus::SubmittedVerified, $submitted->status);
        $this->assertFalse($submitted->isQualifiedForCustomerDisplay());
        $this->assertNull($product->fresh()->qualifiedAgronomistVerification());

        // Admin approves submission -> ApprovedByAdmin qualifies for customer display
        Livewire::actingAs($this->admin)
            ->test(ProductVerificationsIndex::class)
            ->call('openReviewModal', $submitted->id)
            ->set('adminRemarks', 'Approved for storefront badge')
            ->call('approveSubmission')
            ->assertHasNoErrors()
            ->assertDispatched('naati-toast', type: 'success', title: 'Verification Approved');

        $qualified = $product->fresh()->qualifiedAgronomistVerification();
        $this->assertNotNull($qualified);
        $this->assertSame(ProductVerificationStatus::ApprovedByAdmin, $qualified->status);
        $this->assertSame('Dr. Kavitha Rao', $qualified->agronomist->name);
        $this->assertSame(1, ProductVerification::query()->where('product_id', $product->id)->where('is_current', true)->count());

        // Deactivating agronomist immediately disqualifies customer-facing display
        Livewire::actingAs($this->admin)
            ->test(AgronomistsIndex::class)
            ->call('toggleStatus', $agronomist->id)
            ->assertDispatched('naati-toast', type: 'warning', title: 'Agronomist Status Updated');

        $this->assertNull($product->fresh()->qualifiedAgronomistVerification());

        // Inactive agronomist cannot be newly assigned
        try {
            $verService->assignProduct($this->admin, $product, $agronomist->fresh());
            $this->fail('Expected ValidationException for inactive agronomist.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('agronomist_id', $e->errors());
        }

        // Unauthorized role cannot create agronomist or assign verification
        try {
            app(AgronomistService::class)->create($this->orderManager, ['name' => 'No', 'qualification' => 'None']);
            $this->fail('Expected AuthorizationException for unauthorized agronomist create.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        Livewire::actingAs($this->orderManager)
            ->test(ProductVerificationsIndex::class)
            ->assertForbidden();
    }

    public function test_recipes_management_many_to_many_and_publish_workflow(): void
    {
        $productSvc = app(ProductService::class);
        $spinach = $productSvc->create($this->admin, [
            'name' => 'Palak',
            'sku' => 'NB-PAL-1',
            'category_id' => $this->category->id,
            'unit_quantity' => 250,
            'unit_of_measure' => UnitOfMeasure::Gram->value,
            'selling_price_paise' => 2500,
            'actual_price_paise' => 3000,
        ]);
        $paneer = $productSvc->create($this->admin, [
            'name' => 'Malai Paneer',
            'sku' => 'NB-PAN-1',
            'category_id' => $this->category->id,
            'unit_quantity' => 200,
            'unit_of_measure' => UnitOfMeasure::Gram->value,
            'selling_price_paise' => 9000,
            'actual_price_paise' => 10000,
        ]);

        // Create Draft recipe linking 2 products via Livewire
        $thumb = UploadedFile::fake()->image('palak-paneer.jpg', 300, 200);
        Livewire::actingAs($this->admin)
            ->test(RecipeForm::class)
            ->set('title', 'Classic Palak Paneer')
            ->set('short_description', 'Creamy spinach curry')
            ->set('prep_time_minutes', '15')
            ->set('cook_time_minutes', '20')
            ->set('servings', '4')
            ->set('difficulty', RecipeDifficulty::Medium->value)
            ->set('tagsInput', 'Vegetarian, High Protein')
            ->set('ingredients', [
                ['name' => 'Palak', 'quantity' => '250', 'unit' => 'g'],
                ['name' => 'Paneer', 'quantity' => '200', 'unit' => 'g'],
            ])
            ->set('preparationSteps', ['Blanch spinach and blend.', 'Simmer with paneer cubes.'])
            ->set('selectedProductIds', [$spinach->id, $paneer->id])
            ->set('thumbnailUpload', $thumb)
            ->set('status', RecipeStatus::Draft->value)
            ->call('save')
            ->assertHasNoErrors();

        $recipe1 = Recipe::query()->firstOrFail();
        $this->assertSame(RecipeStatus::Draft, $recipe1->status);
        $this->assertCount(2, $recipe1->products);

        // Draft recipe does NOT appear in publishedRecipes()
        $this->assertCount(0, $spinach->publishedRecipes);

        // Create second recipe (Published) linked to Spinach -> Spinach has 2 recipes, 1 published
        $recipe2 = app(RecipeService::class)->create($this->admin, [
            'title' => 'Green Smoothie',
            'ingredients' => [['name' => 'Palak', 'quantity' => '100', 'unit' => 'g']],
            'preparation_steps' => ['Blend with banana and water.'],
            'product_ids' => [$spinach->id],
            'status' => RecipeStatus::Published->value,
        ]);

        $this->assertCount(2, $spinach->fresh()->recipes);
        $this->assertCount(1, $spinach->fresh()->publishedRecipes);
        $this->assertSame($recipe2->id, $spinach->fresh()->publishedRecipes->first()->id);

        // Publish -> Unpublish -> Archive via Livewire RecipesIndex
        Livewire::actingAs($this->admin)
            ->test(RecipesIndex::class)
            ->call('publish', $recipe1->id)
            ->assertDispatched('naati-toast', type: 'success', title: 'Recipe Published');

        $this->assertCount(2, $spinach->fresh()->publishedRecipes);

        Livewire::actingAs($this->admin)
            ->test(RecipesIndex::class)
            ->call('archive', $recipe1->id)
            ->assertDispatched('naati-toast', type: 'warning', title: 'Recipe Archived');

        $this->assertSame(RecipeStatus::Archived, $recipe1->fresh()->status);
        $this->assertCount(1, $spinach->fresh()->publishedRecipes);

        // Unauthorized role cannot access recipes
        Livewire::actingAs($this->orderManager)
            ->test(RecipesIndex::class)
            ->assertForbidden();
    }

    public function test_product_level_nutrition_approval_lifecycle_auto_revocation_and_authorization(): void
    {
        // 1. New product defaults to nutrition_approved = false; empty nutrition cannot display as approved
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class)
            ->set('name', 'Organic Beetroot')
            ->set('sku', 'NB-BET-1')
            ->set('category_id', (string) $this->category->id)
            ->set('packages.0.selling_price_rupees', '50')
            ->set('packages.0.actual_price_rupees', '60')
            ->set('packages.0.quantity', '1')
            ->set('packages.0.unit_of_measure', UnitOfMeasure::Kilogram->value)
            ->call('save')
            ->assertHasNoErrors();

        $beetroot = Product::query()->where('sku', 'NB-BET-1')->firstOrFail();
        $this->assertFalse($beetroot->nutrition_approved);
        $this->assertFalse($beetroot->hasApprovedNutrition());
        $this->assertCount(0, $beetroot->approvedNutritionFacts());

        // PH2: Approving with 0 nutrition facts is rejected with a validation error on the checkbox
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $beetroot])
            ->set('nutrition_approved', true)
            ->call('save')
            ->assertHasErrors(['nutrition_approved']);

        $beetroot->refresh();
        $this->assertFalse($beetroot->nutrition_approved);
        $this->assertFalse($beetroot->hasApprovedNutrition());
        $this->assertCount(0, $beetroot->approvedNutritionFacts());

        // 2. Save multiple nutrition facts while approval is disabled -> unapproved exposes none
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $beetroot])
            ->set('nutrition_approved', false)
            ->set('nutrition_serving_basis', NutritionServingBasis::Per100G->value)
            ->call('addNutritionFact')
            ->set('nutritionFacts.0.nutrition_type', NutritionType::Calories->value)
            ->set('nutritionFacts.0.value', '43')
            ->call('addNutritionFact')
            ->set('nutritionFacts.1.nutrition_type', NutritionType::Protein->value)
            ->set('nutritionFacts.1.value', '1.6')
            ->call('save')
            ->assertHasNoErrors();

        $beetroot->refresh();
        $this->assertFalse($beetroot->nutrition_approved);
        $this->assertCount(2, $beetroot->nutritionFacts);
        $this->assertCount(0, $beetroot->approvedNutritionFacts());

        // 3. Approve nutrition -> exposes all nutrition facts and logs audit
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $beetroot])
            ->set('nutrition_approved', true)
            ->call('save')
            ->assertHasNoErrors();

        $beetroot->refresh();
        $this->assertTrue($beetroot->nutrition_approved);
        $this->assertTrue($beetroot->hasApprovedNutrition());
        $this->assertCount(2, $beetroot->approvedNutritionFacts());
        $this->assertGreaterThanOrEqual(1, AdminAuditLog::query()->where('action', 'product.nutrition_approved')->where('subject_id', $beetroot->id)->count());

        // 4. Editing unrelated product fields (name, selling price) preserves nutrition_approved = true
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $beetroot])
            ->set('name', 'Organic Red Beetroot')
            ->set('packages.0.selling_price_rupees', '48')
            ->call('save')
            ->assertHasNoErrors();

        $beetroot->refresh();
        $this->assertSame('Organic Red Beetroot', $beetroot->name);
        $this->assertTrue($beetroot->nutrition_approved);
        $this->assertCount(2, $beetroot->approvedNutritionFacts());

        // 5. Changing a nutrition value automatically revokes approval (even if nutrition_approved stays true)
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $beetroot])
            ->set('nutritionFacts.0.value', '44')
            ->call('save')
            ->assertHasNoErrors();

        $beetroot->refresh();
        $this->assertFalse($beetroot->nutrition_approved);
        $this->assertCount(2, $beetroot->nutritionFacts);
        $this->assertCount(0, $beetroot->approvedNutritionFacts());
        $this->assertGreaterThanOrEqual(1, AdminAuditLog::query()->where('action', 'product.nutrition_revoked')->where('subject_id', $beetroot->id)->count());

        // 6. Re-approve, then manually revoke -> hides facts without deleting them
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $beetroot])
            ->set('nutrition_approved', true)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue($beetroot->fresh()->nutrition_approved);

        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $beetroot->fresh()])
            ->set('nutrition_approved', false)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertFalse($beetroot->fresh()->nutrition_approved);
        $this->assertCount(2, $beetroot->fresh()->nutritionFacts);
        $this->assertCount(0, $beetroot->fresh()->approvedNutritionFacts());

        // 7. Unauthorized user with products.update but WITHOUT products.manage-nutrition cannot approve/revoke
        $catalogEditor = User::factory()->create(['account_status' => AccountStatus::Active]);
        $catalogEditor->givePermissionTo(['products.view', 'products.update']);

        Livewire::actingAs($catalogEditor)
            ->test(ProductForm::class, ['product' => $beetroot->fresh()])
            ->set('nutrition_approved', true)
            ->call('save')
            ->assertForbidden();

        try {
            app(ProductService::class)->update($catalogEditor, $beetroot->fresh(), [
                'name' => $beetroot->name,
                'sku' => $beetroot->sku,
                'category_id' => $this->category->id,
                'unit_quantity' => 1,
                'unit_of_measure' => UnitOfMeasure::Kilogram->value,
                'selling_price_paise' => 4800,
                'actual_price_paise' => 6000,
                'nutrition_approved' => true,
            ]);
            $this->fail('Expected AuthorizationException when unauthorized user sets nutrition_approved.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }
}
