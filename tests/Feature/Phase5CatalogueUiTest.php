<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Categories\Index as CategoriesIndex;
use App\Livewire\Admin\Products\Form as ProductForm;
use App\Livewire\Admin\Products\Index as ProductsIndex;
use App\Livewire\Admin\Products\Show as ProductShow;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\CatalogueMediaService;
use App\Services\CategoryService;
use App\Services\ProductService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase5CatalogueUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSafeTestDatabaseConnection();
        $this->seed(RoleSeeder::class);
        Storage::fake(CatalogueMediaService::DISK);
    }

    private function createStaff(AdminRole $role, string $prefix = 'staff'): User
    {
        $user = User::factory()->create([
            'email' => $prefix.'.'.bin2hex(random_bytes(3)).'@naatibasket.test',
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole($role->value);

        return $user;
    }

    public function test_mysql_schema_constraints_and_eloquent_relationships(): void
    {
        $admin = $this->createStaff(AdminRole::Admin, 'schemaadm');
        $catService = app(CategoryService::class);
        $prodService = app(ProductService::class);

        $cat = $catService->create($admin, [
            'name' => 'Fresh Vegetables',
            'name_kn' => 'ತಾಜಾ ತರಕಾರಿಗಳು',
            'slug' => 'fresh-vegetables',
            'is_active' => true,
        ]);

        $product = $prodService->create($admin, [
            'category_id' => $cat->id,
            'sku' => 'NB-PRD-0101',
            'name' => 'Tomato',
            'name_kn' => 'ಟೊಮೆಟೊ',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'selling_price_paise' => 3800,
            'actual_price_paise' => 4500,
            'is_active' => true,
        ], [
            ['path' => 'catalogue/products/a.jpg', 'mime' => 'image/jpeg', 'size' => 1024, 'original_name' => 'a.jpg', 'is_primary' => true],
            ['path' => 'catalogue/products/b.jpg', 'mime' => 'image/jpeg', 'size' => 1024, 'original_name' => 'b.jpg', 'is_primary' => false],
        ]);

        // Eloquent relationships: belongsTo(Category), hasMany(Product), hasMany(ProductImage), hasOne(primaryImage)
        $this->assertSame($cat->id, $product->category->id);
        $this->assertCount(1, $cat->products);
        $this->assertCount(2, $product->images);
        $this->assertSame('a.jpg', $product->primaryImage->original_name);

        // MariaDB UNIQUE (product_id, primary_flag) blocks a second is_primary = 1 row
        try {
            ProductImage::create([
                'product_id' => $product->id,
                'disk' => 'local',
                'path' => 'catalogue/products/c.jpg',
                'mime_type' => 'image/jpeg',
                'size_bytes' => 1024,
                'is_primary' => true,
                'display_order' => 3,
            ]);
            $this->fail('Expected QueryException on product_images_single_primary_unique.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // MariaDB CHECK (selling_price_paise <= actual_price_paise) enforced at DB level
        try {
            DB::table('products')->where('id', $product->id)->update(['selling_price_paise' => 9000]);
            $this->fail('Expected QueryException on products_price_order_check.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // MariaDB restrictOnDelete prevents deleting category referenced by product
        try {
            DB::table('categories')->where('id', $cat->id)->delete();
            $this->fail('Expected QueryException on category_id restrictOnDelete.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_category_lifecycle_hierarchy_search_filter_reorder_and_image_upload(): void
    {
        $superAdmin = $this->createStaff(AdminRole::SuperAdmin, 'catsa');
        $this->actingAs($superAdmin);

        $catImage = UploadedFile::fake()->image('greens.png', 200, 200);

        Livewire::test(CategoriesIndex::class)
            ->call('openCreateModal')
            ->set('name', 'Traditional Greens')
            ->set('name_kn', 'ಸೊಪ್ಪುಗಳು')
            ->set('slug', 'traditional-greens')
            ->set('is_featured', true)
            ->set('is_active', true)
            ->set('imageUpload', $catImage)
            ->call('save')
            ->assertHasNoErrors();

        $parentCat = Category::where('slug', 'traditional-greens')->firstOrFail();
        Storage::disk(CatalogueMediaService::DISK)->assertExists($parentCat->image_path);

        // Create child & inactive category
        Livewire::test(CategoriesIndex::class)
            ->call('openCreateModal')
            ->set('name', 'Aromatic Herbs')
            ->set('slug', 'aromatic-herbs')
            ->set('parent_id', (string) $parentCat->id)
            ->set('is_active', true)
            ->call('save')
            ->assertHasNoErrors();

        $childCat = Category::where('slug', 'aromatic-herbs')->firstOrFail();
        $this->assertSame(1, $childCat->depth);

        // Cycle prevention: cannot move parent under child
        Livewire::test(CategoriesIndex::class)
            ->call('openEditModal', $parentCat->id)
            ->set('parent_id', (string) $childCat->id)
            ->call('save')
            ->assertHasErrors(['parent_id']);

        // Search English & Kannada
        Livewire::test(CategoriesIndex::class)
            ->set('search', 'ಸೊಪ್ಪುಗಳು')
            ->assertSee('Traditional Greens')
            ->assertDontSee('/aromatic-herbs');

        // Reorder & delete child (unused)
        Livewire::test(CategoriesIndex::class)
            ->call('moveOrder', $childCat->id, 'up');

        // Cannot delete parent while child exists
        try {
            app(CategoryService::class)->delete($superAdmin, $parentCat, app(CatalogueMediaService::class));
            $this->fail('Expected ValidationException when deleting parent with children.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('delete', $e->errors());
        }

        // Assign active product to parent -> cannot deactivate parent
        app(ProductService::class)->create($superAdmin, [
            'category_id' => $parentCat->id,
            'sku' => 'NB-PRD-0201',
            'name' => 'Coriander Leaves',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Bunch->value,
            'selling_price_paise' => 1500,
            'actual_price_paise' => 2000,
            'is_active' => true,
        ]);

        try {
            app(CategoryService::class)->toggleStatus($superAdmin, $parentCat, false);
            $this->fail('Expected ValidationException when deactivating category with active products.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
    }

    public function test_product_multiple_images_preview_primary_edit_and_safe_cleanup(): void
    {
        $admin = $this->createStaff(AdminRole::Admin, 'prodadm');
        $this->actingAs($admin);

        $cat = app(CategoryService::class)->create($admin, [
            'name' => 'Fresh Vegetables',
            'slug' => 'fresh-veg',
            'is_active' => true,
        ]);

        $img1 = UploadedFile::fake()->image('tomato-1.jpg', 300, 300);
        $img2 = UploadedFile::fake()->image('tomato-2.png', 300, 300);
        $img3 = UploadedFile::fake()->image('tomato-3.webp', 300, 300);

        Livewire::test(ProductForm::class)
            ->set('name', 'Naati Tomato')
            ->set('name_kn', 'ನಾಟಿ ಟೊಮೆಟೊ')
            ->set('sku', 'NB-PRD-9001')
            ->set('category_id', (string) $cat->id)
            ->set('packages.0.quantity', '1')
            ->set('packages.0.unit_of_measure', UnitOfMeasure::Kilogram->value)
            ->set('packages.0.selling_price_rupees', '38.00')
            ->set('packages.0.actual_price_rupees', '45.00')
            ->set('pendingUploads', [$img1, $img2])
            ->set('pendingUploads', [$img3])
            ->call('removeStagedImage', 1)
            ->call('setPrimaryImage', 'staged:1')
            ->call('save')
            ->assertHasNoErrors();

        $product = Product::where('sku', 'NB-PRD-9001')->with(['images', 'primaryImage'])->firstOrFail();
        $this->assertSame(3800, $product->selling_price_paise);
        $this->assertSame(4500, $product->actual_price_paise);
        $this->assertCount(2, $product->images);
        $this->assertSame('tomato-3.webp', $product->primaryImage->original_name);

        foreach ($product->images as $img) {
            Storage::disk(CatalogueMediaService::DISK)->assertExists($img->path);
        }

        // Edit: remove current primary, add new image -> replacement primary promoted, old file deleted
        $oldPrimary = $product->primaryImage;
        $keptImage = $product->images->firstWhere('id', '!=', $oldPrimary->id);
        $img4 = UploadedFile::fake()->image('tomato-4.jpg', 300, 300);

        Livewire::test(ProductForm::class, ['product' => $product])
            ->call('removeExistingImage', $oldPrimary->id)
            ->set('pendingUploads', [$img4])
            ->call('save')
            ->assertHasNoErrors();

        $product->refresh()->load(['images', 'primaryImage']);
        $this->assertCount(2, $product->images);
        $this->assertNotNull($product->primaryImage);
        $this->assertSame($keptImage->id, $product->primaryImage->id);
        Storage::disk(CatalogueMediaService::DISK)->assertMissing($oldPrimary->path);
        Storage::disk(CatalogueMediaService::DISK)->assertExists($keptImage->path);

        // Catalogue & Details render DB records cleanly
        Livewire::test(ProductsIndex::class)
            ->set('search', 'ನಾಟಿ ಟೊಮೆಟೊ')
            ->assertSee('Naati Tomato')
            ->assertSee('38.00')
            ->assertSee('45.00');

        Livewire::test(ProductShow::class, ['product' => $product])
            ->assertSee('Naati Tomato')
            ->assertSee('NB-PRD-9001');
    }

    public function test_image_validation_limits_and_failed_transaction_preserve_files(): void
    {
        $admin = $this->createStaff(AdminRole::Admin, 'imgval');
        $this->actingAs($admin);

        $cat = app(CategoryService::class)->create($admin, [
            'name' => 'Spices',
            'slug' => 'spices',
            'is_active' => true,
        ]);

        $badMime = UploadedFile::fake()->create('malware.php', 10, 'application/x-php');
        $oversized = UploadedFile::fake()->image('huge.jpg')->size(3000);

        Livewire::test(ProductForm::class)
            ->set('pendingUploads', [$badMime])
            ->assertHasErrors(['images'])
            ->set('pendingUploads', [$oversized])
            ->assertHasErrors(['images']);

        $nine = [];
        for ($i = 1; $i <= 9; $i++) {
            $nine[] = UploadedFile::fake()->image("img-{$i}.jpg", 100, 100);
        }
        Livewire::test(ProductForm::class)
            ->set('pendingUploads', $nine)
            ->assertHasErrors(['images']);

        // Failed save (selling > actual) must not leave orphaned files
        $validImg = UploadedFile::fake()->image('onion.jpg', 100, 100);
        Livewire::test(ProductForm::class)
            ->set('name', 'Invalid Onion')
            ->set('sku', 'NB-PRD-9991')
            ->set('category_id', (string) $cat->id)
            ->set('packages.0.quantity', '1')
            ->set('packages.0.unit_of_measure', UnitOfMeasure::Kilogram->value)
            ->set('packages.0.selling_price_rupees', '60.00')
            ->set('packages.0.actual_price_rupees', '40.00')
            ->set('pendingUploads', [$validImg])
            ->call('save')
            ->assertHasErrors(['packages']);

        $this->assertSame([], Storage::disk(CatalogueMediaService::DISK)->files(CatalogueMediaService::DIRECTORY_PRODUCTS));
    }

    public function test_approved_permission_matrix_and_live_toggle_authorization(): void
    {
        $superAdmin = $this->createStaff(AdminRole::SuperAdmin, 'perm_sa');
        $admin = $this->createStaff(AdminRole::Admin, 'perm_adm');
        $localManager = $this->createStaff(AdminRole::LocalStoreManager, 'perm_lsm');
        $orderManager = $this->createStaff(AdminRole::OrderManager, 'perm_om');
        $packingStaff = $this->createStaff(AdminRole::PackingStaff, 'perm_pack');
        $customer = User::factory()->create(['account_status' => AccountStatus::Active]);

        $cat = app(CategoryService::class)->create($superAdmin, ['name' => 'Pulses', 'slug' => 'pulses', 'is_active' => true]);
        $product = app(ProductService::class)->create($superAdmin, [
            'category_id' => $cat->id,
            'sku' => 'NB-PRD-0104',
            'name' => 'Toor Dal',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Pack->value,
            'selling_price_paise' => 18500,
            'actual_price_paise' => 21000,
            'is_active' => true,
        ]);

        // Admin: view, create, update, reorder, toggle-status; NO delete
        $this->assertTrue(Gate::forUser($admin)->allows('create', Category::class));
        $this->assertTrue(Gate::forUser($admin)->allows('toggleStatus', $cat));
        $this->assertTrue(Gate::forUser($admin)->allows('reorder', Category::class));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $cat));
        $this->assertTrue(Gate::forUser($admin)->allows('toggleStatus', $product));
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $product));

        // Super Admin: unrestricted (can delete)
        $this->assertTrue(Gate::forUser($superAdmin)->allows('delete', $cat));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('delete', $product));

        // Local Store Manager: view categories/products + product toggleStatus ONLY
        $this->actingAs($localManager)->get(route('admin.categories.index'))->assertOk();
        $this->actingAs($localManager)->get(route('admin.products.index'))->assertOk();
        $this->actingAs($localManager)->get(route('admin.products.show', $product))->assertOk();
        $this->actingAs($localManager)->get(route('admin.products.create'))->assertForbidden();
        $this->actingAs($localManager)->get(route('admin.products.edit', $product))->assertForbidden();
        $this->assertTrue(Gate::forUser($localManager)->allows('toggleStatus', $product));
        $this->assertFalse(Gate::forUser($localManager)->allows('toggleStatus', $cat));

        Livewire::actingAs($localManager)
            ->test(ProductsIndex::class)
            ->call('toggleLive', $product->id);
        $this->assertFalse($product->fresh()->is_active);

        // Order Manager: category view & product view ONLY (cannot toggle)
        $this->actingAs($orderManager)->get(route('admin.categories.index'))->assertOk();
        $this->actingAs($orderManager)->get(route('admin.products.index'))->assertOk();
        $this->actingAs($orderManager)->get(route('admin.products.show', $product))->assertOk();
        $this->actingAs($orderManager)->get(route('admin.products.create'))->assertForbidden();
        $this->assertFalse(Gate::forUser($orderManager)->allows('toggleStatus', $product));

        // Other operational roles & Customer: 0 catalogue permissions
        foreach ([$packingStaff, $customer] as $denied) {
            $this->actingAs($denied)->get(route('admin.categories.index'))->assertForbidden();
            $this->actingAs($denied)->get(route('admin.products.index'))->assertForbidden();
            $this->actingAs($denied)->get(route('admin.products.show', $product))->assertForbidden();
        }
        $this->assertCount(0, Role::findByName(CustomerRole::Customer->value, 'web')->permissions);
    }

    public function test_hierarchical_category_dropdown_and_descendant_filtering_and_stable_search_ids(): void
    {
        $admin = $this->createStaff(AdminRole::Admin, 'hier_adm');
        $this->actingAs($admin);

        $catService = app(CategoryService::class);
        $prodService = app(ProductService::class);

        $vegetables = $catService->create($admin, ['name' => 'Vegetables', 'slug' => 'vegetables', 'display_order' => 1, 'is_active' => true]);
        $tomato = $catService->create($admin, ['parent_id' => $vegetables->id, 'name' => 'Tomato', 'slug' => 'tomato', 'display_order' => 1, 'is_active' => true]);
        $cherryTomato = $catService->create($admin, ['parent_id' => $tomato->id, 'name' => 'Cherry Tomato', 'slug' => 'cherry-tomato', 'display_order' => 1, 'is_active' => true]);
        $onion = $catService->create($admin, ['parent_id' => $vegetables->id, 'name' => 'Onion', 'slug' => 'onion', 'display_order' => 2, 'is_active' => true]);
        $groceries = $catService->create($admin, ['name' => 'Groceries', 'slug' => 'groceries', 'display_order' => 2, 'is_active' => true]);
        $toorDal = $catService->create($admin, ['parent_id' => $groceries->id, 'name' => 'Toor Dal', 'slug' => 'toor-dal', 'display_order' => 1, 'is_active' => true]);
        $emptyCat = $catService->create($admin, ['name' => 'Empty Shelf', 'slug' => 'empty-shelf', 'display_order' => 3, 'is_active' => true]);
        $inactiveCat = $catService->create($admin, ['name' => 'Hidden Season', 'slug' => 'hidden-season', 'display_order' => 4, 'is_active' => false]);

        $prodService->create($admin, [
            'category_id' => $vegetables->id,
            'sku' => 'NB-PRD-1001',
            'name' => 'Mixed Veg Basket',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Pack->value,
            'selling_price_paise' => 12000,
            'actual_price_paise' => 14000,
            'is_active' => true,
        ]);
        $prodService->create($admin, [
            'category_id' => $tomato->id,
            'sku' => 'NB-PRD-1002',
            'name' => 'Naati Tomato',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'selling_price_paise' => 3800,
            'actual_price_paise' => 4500,
            'is_active' => true,
        ]);
        $prodService->create($admin, [
            'category_id' => $cherryTomato->id,
            'sku' => 'NB-PRD-1003',
            'name' => 'Red Cherry Tomato',
            'unit_quantity' => 250,
            'unit_of_measure' => UnitOfMeasure::Gram->value,
            'selling_price_paise' => 5500,
            'actual_price_paise' => 6500,
            'is_active' => true,
        ]);
        $prodService->create($admin, [
            'category_id' => $onion->id,
            'sku' => 'NB-PRD-1004',
            'name' => 'Nashik Onion',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'selling_price_paise' => 3400,
            'actual_price_paise' => 4200,
            'is_active' => true,
        ]);
        $prodService->create($admin, [
            'category_id' => $toorDal->id,
            'sku' => 'NB-PRD-1005',
            'name' => 'Desi Toor Dal',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Pack->value,
            'selling_price_paise' => 18500,
            'actual_price_paise' => 21000,
            'is_active' => true,
        ]);

        // 1. Hierarchical dropdown order & indentation (excluding inactive categories)
        $options = $catService->activeHierarchyOptions();
        $this->assertSame([
            (string) $vegetables->id => 'Vegetables',
            (string) $tomato->id => '— Tomato',
            (string) $cherryTomato->id => '— — Cherry Tomato',
            (string) $onion->id => '— Onion',
            (string) $groceries->id => 'Groceries',
            (string) $toorDal->id => '— Toor Dal',
            (string) $emptyCat->id => 'Empty Shelf',
        ], $options);
        $this->assertArrayNotHasKey((string) $inactiveCat->id, $options);

        // 2. All Categories shows all products
        $component = Livewire::test(ProductsIndex::class)
            ->assertSee('Mixed Veg Basket')
            ->assertSee('Naati Tomato')
            ->assertSee('Red Cherry Tomato')
            ->assertSee('Nashik Onion')
            ->assertSee('Desi Toor Dal')
            ->assertSeeHtml('id="input-search"')
            ->assertSeeHtml('wire:model.live.debounce.400ms="search"');

        // 3. Selecting parent Vegetables shows direct + all descendant products (Tomato, Cherry Tomato, Onion), not Groceries
        $component->set('categoryFilter', (string) $vegetables->id)
            ->assertSee('Mixed Veg Basket')
            ->assertSee('Naati Tomato')
            ->assertSee('Red Cherry Tomato')
            ->assertSee('Nashik Onion')
            ->assertDontSee('Desi Toor Dal')
            ->assertSeeHtml('id="input-search"');

        // 4. Selecting child Tomato shows Tomato + Cherry Tomato, not Mixed Veg Basket / Onion / Toor Dal
        $component->set('categoryFilter', (string) $tomato->id)
            ->assertSee('Naati Tomato')
            ->assertSee('Red Cherry Tomato')
            ->assertDontSee('Mixed Veg Basket')
            ->assertDontSee('Nashik Onion')
            ->assertDontSee('Desi Toor Dal');

        // 5. Combined search + hierarchical category filter + clear search
        $component->set('search', 'Cherry')
            ->assertSee('Red Cherry Tomato')
            ->assertDontSee('Naati Tomato')
            ->set('search', '')
            ->assertSee('Naati Tomato')
            ->assertSee('Red Cherry Tomato');

        // 6. Selecting empty category displays empty state
        $component->set('categoryFilter', (string) $emptyCat->id)
            ->assertSee('No products found');
    }
}
