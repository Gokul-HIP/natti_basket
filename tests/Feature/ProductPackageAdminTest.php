<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Products\Form as ProductForm;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\CatalogueMediaService;
use App\Services\ProductService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ProductPackageAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake(CatalogueMediaService::DISK);
    }

    public function test_admin_can_create_product_with_multiple_package_options(): void
    {
        $admin = $this->staff();
        $category = $this->category();

        Livewire::actingAs($admin)
            ->test(ProductForm::class)
            ->assertDontSee('Pricing & Unit')
            ->assertSee('Package Sizes / Selling Options')
            ->assertSee('Shelf Life')
            ->assertSee('nb-select', false)
            ->assertSee('data-testid="package-unit-0"', false)
            ->set('name', 'Tomato Packs')
            ->set('sku', 'NB-PKG-1001')
            ->set('category_id', (string) $category->id)
            ->set('shelf_life', '3–5 days')
            ->call('addPackage')
            ->call('addPackage')
            ->set('packages.0.quantity', '0.25')
            ->set('packages.0.unit_of_measure', UnitOfMeasure::Kilogram->value)
            ->set('packages.0.selling_price_rupees', '12')
            ->set('packages.0.actual_price_rupees', '15')
            ->set('packages.0.is_default', false)
            ->set('packages.1.quantity', '0.5')
            ->set('packages.1.unit_of_measure', UnitOfMeasure::Kilogram->value)
            ->set('packages.1.selling_price_rupees', '22')
            ->set('packages.1.actual_price_rupees', '25')
            ->set('packages.1.is_default', true)
            ->set('packages.2.quantity', '1')
            ->set('packages.2.unit_of_measure', UnitOfMeasure::Kilogram->value)
            ->set('packages.2.selling_price_rupees', '40')
            ->set('packages.2.actual_price_rupees', '45')
            ->set('packages.2.is_default', false)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.products.show', Product::query()->where('sku', 'NB-PKG-1001')->first()));

        $product = Product::query()->where('sku', 'NB-PKG-1001')->firstOrFail();
        $this->assertCount(3, $product->packages);
        $this->assertSame(2200, $product->selling_price_paise);
        $this->assertSame(0.5, (float) $product->unit_quantity);
        $this->assertSame('3–5 days', $product->shelf_life);
        $this->assertTrue($product->packages->firstWhere('is_default', true)->selling_price_paise === 2200);
    }

    public function test_edit_form_loads_packages_and_shelf_life_without_standalone_pricing_section(): void
    {
        $admin = $this->staff();
        $product = $this->makeProductWithPackages($admin);
        $product->update(['shelf_life' => '5–7 days']);

        Livewire::actingAs($admin)
            ->test(ProductForm::class, ['product' => $product->fresh(['packages'])])
            ->assertDontSee('Pricing & Unit')
            ->assertSee('Package Sizes / Selling Options')
            ->assertSee('nb-select', false)
            ->assertSee('data-testid="package-unit-0"', false)
            ->assertSet('shelf_life', '5–7 days')
            ->set('shelf_life', '2 weeks')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('2 weeks', $product->fresh()->shelf_life);
        $this->assertCount(2, $product->fresh()->packages);
    }

    public function test_admin_can_edit_add_and_remove_packages_without_losing_unchanged_rows(): void
    {
        $admin = $this->staff();
        $product = $this->makeProductWithPackages($admin);

        $keptId = $product->packages->firstWhere('is_default', true)->id;
        $removeId = $product->packages->firstWhere('is_default', false)->id;

        Livewire::actingAs($admin)
            ->test(ProductForm::class, ['product' => $product])
            ->assertSet('packages.0.id', $keptId)
            ->call('removePackage', 1)
            ->call('addPackage')
            ->set('packages.1.quantity', '2')
            ->set('packages.1.unit_of_measure', UnitOfMeasure::Kilogram->value)
            ->set('packages.1.selling_price_rupees', '76')
            ->set('packages.1.actual_price_rupees', '80')
            ->set('packages.1.is_default', false)
            ->set('name', 'Tomato Packs Updated')
            ->call('save')
            ->assertHasNoErrors();

        $product->refresh()->load('packages');
        $this->assertSame('Tomato Packs Updated', $product->name);
        $this->assertTrue($product->packages->contains('id', $keptId));
        $this->assertFalse($product->packages->contains('id', $removeId));
        $this->assertCount(2, $product->packages);
        $this->assertNotNull($product->packages->firstWhere('quantity', 2));
    }

    public function test_invalid_package_values_and_foreign_package_ids_are_rejected(): void
    {
        $admin = $this->staff();
        $product = $this->makeProductWithPackages($admin);
        $other = $this->makeProductWithPackages($admin, 'NB-PKG-OTHER');

        Livewire::actingAs($admin)
            ->test(ProductForm::class, ['product' => $product])
            ->set('packages.0.quantity', '0')
            ->call('save')
            ->assertHasErrors(['packages.0.quantity']);

        $service = app(ProductService::class);
        $this->expectException(ValidationException::class);
        $service->update($admin, $product, [
            'name' => $product->name,
            'sku' => $product->sku,
            'category_id' => $product->category_id,
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 4500,
            'packages' => [[
                'id' => $other->packages->first()->id,
                'quantity' => 1,
                'unit_of_measure' => UnitOfMeasure::Kilogram->value,
                'selling_price_paise' => 4000,
                'actual_price_paise' => 4500,
                'is_default' => true,
            ]],
        ]);
    }

    public function test_exactly_one_default_is_enforced_and_legacy_products_remain_valid(): void
    {
        $admin = $this->staff();
        $category = $this->category();

        $legacy = app(ProductService::class)->create($admin, [
            'category_id' => $category->id,
            'sku' => 'NB-LEGACY-1',
            'name' => 'Legacy Onion',
            'unit_quantity' => 5,
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'selling_price_paise' => 5000,
            'actual_price_paise' => 6000,
            'packages' => [],
        ]);

        $this->assertCount(0, $legacy->packages);
        $this->assertSame(5000, $legacy->selling_price_paise);

        Livewire::actingAs($admin)
            ->test(ProductForm::class)
            ->set('name', 'Spinach')
            ->set('sku', 'NB-SPN-PKG')
            ->set('category_id', (string) $category->id)
            ->call('addPackage')
            ->set('packages.0.quantity', '1')
            ->set('packages.0.unit_of_measure', UnitOfMeasure::Bunch->value)
            ->set('packages.0.selling_price_rupees', '20')
            ->set('packages.0.actual_price_rupees', '22')
            ->set('packages.0.is_default', true)
            ->set('packages.1.quantity', '2')
            ->set('packages.1.unit_of_measure', UnitOfMeasure::Bunch->value)
            ->set('packages.1.selling_price_rupees', '38')
            ->set('packages.1.actual_price_rupees', '40')
            ->set('packages.1.is_default', true)
            ->call('save')
            ->assertHasErrors(['packages']);
    }

    private function staff(): User
    {
        $user = User::factory()->create([
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole(AdminRole::Admin->value);

        return $user;
    }

    private function category(): Category
    {
        return Category::query()->create([
            'name' => 'Veg',
            'slug' => 'veg-'.uniqid(),
            'is_active' => true,
        ]);
    }

    private function makeProductWithPackages(User $admin, string $sku = 'NB-PKG-BASE'): Product
    {
        return app(ProductService::class)->create($admin, [
            'category_id' => $this->category()->id,
            'sku' => $sku,
            'name' => 'Tomato Packs',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 4500,
            'packages' => [
                [
                    'quantity' => 1,
                    'unit_of_measure' => UnitOfMeasure::Kilogram->value,
                    'selling_price_paise' => 4000,
                    'actual_price_paise' => 4500,
                    'is_default' => true,
                ],
                [
                    'quantity' => 0.5,
                    'unit_of_measure' => UnitOfMeasure::Kilogram->value,
                    'selling_price_paise' => 2200,
                    'actual_price_paise' => 2500,
                    'is_default' => false,
                ],
            ],
        ])->load('packages');
    }
}
