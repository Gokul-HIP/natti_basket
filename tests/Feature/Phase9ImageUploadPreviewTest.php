<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Agronomists\Form as AgronomistForm;
use App\Livewire\Admin\Products\Form as ProductForm;
use App\Models\Agronomist;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\AgronomistService;
use App\Services\CatalogueMediaService;
use App\Services\ProductService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class Phase9ImageUploadPreviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(CatalogueMediaService::DISK);
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole(AdminRole::Admin->value);

        $this->category = Category::create([
            'name' => 'Fresh Greens',
            'slug' => 'fresh-greens',
            'is_active' => true,
        ]);
    }

    public function test_product_highlight_icon_preview_independent_rows_replace_remove_and_cleanup(): void
    {
        $icon1 = UploadedFile::fake()->image('icon1.png', 120, 120);
        $icon2 = UploadedFile::fake()->image('icon2.png', 120, 120);

        // 1 & 4. New Product Highlight icon preview & multiple rows maintain independent previews
        $component = Livewire::actingAs($this->admin)
            ->test(ProductForm::class)
            ->set('name', 'Organic Spinach')
            ->set('sku', 'NB-HL-1')
            ->set('category_id', (string) $this->category->id)
            ->set('packages.0.quantity', '250')
            ->set('packages.0.unit_of_measure', UnitOfMeasure::Gram->value)
            ->set('packages.0.selling_price_rupees', '30')
            ->set('packages.0.actual_price_rupees', '35')
            ->call('addHighlight')
            ->set('highlights.0.title', 'Farm Fresh')
            ->set('highlightIconUploads.0', $icon1)
            ->call('addHighlight')
            ->set('highlights.1.title', 'Zero Pesticides')
            ->set('highlightIconUploads.1', $icon2)
            ->assertSee('New Icon')
            ->assertSee('icon1.png')
            ->assertSee('icon2.png');

        // Clearing row 0 temp selection must NOT affect row 1 preview
        $component->call('removeHighlightIcon', 0)
            ->assertDispatched('naati-toast', type: 'info', title: 'Icon Selection Cleared')
            ->assertDontSee('icon1.png')
            ->assertSee('icon2.png');

        // Re-select icon1 on row 0 and save
        $icon1Again = UploadedFile::fake()->image('icon1_saved.png', 120, 120);
        $component->set('highlightIconUploads.0', $icon1Again)
            ->call('save')
            ->assertHasNoErrors();

        /** @var Product $product */
        $product = Product::query()->where('sku', 'NB-HL-1')->with('highlights')->firstOrFail();
        $this->assertCount(2, $product->highlights);
        $origPath0 = $product->highlights[0]->icon_path;
        $origPath1 = $product->highlights[1]->icon_path;
        $this->assertNotNull($origPath0);
        $this->assertNotNull($origPath1);
        Storage::disk(CatalogueMediaService::DISK)->assertExists($origPath0);
        Storage::disk(CatalogueMediaService::DISK)->assertExists($origPath1);

        // 2 & 10. Existing icon preview on Edit & cancelling edit preserves original saved file
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $product])
            ->assertSee('Saved Icon')
            ->call('removeHighlightIcon', 0)
            ->assertSee('Pending Removal')
            ->assertDispatched('naati-toast', type: 'info', title: 'Icon Marked for Removal');

        // Not saved -> DB and physical file remain intact
        $this->assertSame($origPath0, $product->fresh()->highlights[0]->icon_path);
        Storage::disk(CatalogueMediaService::DISK)->assertExists($origPath0);

        // 3 & 11. Replace row 0 icon and remove row 1 icon -> cleans up old files after commit
        $replacement = UploadedFile::fake()->image('icon1_new.png', 120, 120);
        Livewire::actingAs($this->admin)
            ->test(ProductForm::class, ['product' => $product])
            ->set('highlightIconUploads.0', $replacement)
            ->call('removeHighlightIcon', 1)
            ->call('save')
            ->assertHasNoErrors();

        $freshHighlights = $product->fresh()->highlights;
        $this->assertNotSame($origPath0, $freshHighlights[0]->icon_path);
        $this->assertNull($freshHighlights[1]->icon_path);
        Storage::disk(CatalogueMediaService::DISK)->assertMissing($origPath0);
        Storage::disk(CatalogueMediaService::DISK)->assertMissing($origPath1);
        Storage::disk(CatalogueMediaService::DISK)->assertExists($freshHighlights[0]->icon_path);
    }

    public function test_agronomist_photo_preview_placeholder_replace_remove_and_cancel_safety(): void
    {
        // 5. Placeholder shown initially, then preview when file selected
        $photo = UploadedFile::fake()->image('agro.jpg', 200, 200);
        Livewire::actingAs($this->admin)
            ->test(AgronomistForm::class)
            ->assertSee('No photo uploaded')
            ->set('name', 'Dr. Kavitha Rao')
            ->set('qualification', 'Ph.D. Agronomy')
            ->set('photoUpload', $photo)
            ->assertSee('New Selection')
            ->assertSee('agro.jpg')
            ->call('save')
            ->assertHasNoErrors();

        $agronomist = Agronomist::query()->firstOrFail();
        $origPath = $agronomist->photo_path;
        $this->assertNotNull($origPath);
        Storage::disk(CatalogueMediaService::DISK)->assertExists($origPath);

        // 6 & 7. Existing photo preview; clearing temp selection restores Saved Photo without removing existing
        $tempPhoto = UploadedFile::fake()->image('temp_agro.png', 200, 200);
        Livewire::actingAs($this->admin)
            ->test(AgronomistForm::class, ['agronomist' => $agronomist])
            ->assertSee('Saved Photo')
            ->set('photoUpload', $tempPhoto)
            ->assertSee('New Selection')
            ->call('removePhoto')
            ->assertSee('Saved Photo')
            ->call('removePhoto')
            ->assertSee('Pending Removal');

        // 10. Cancelled edit preserves original saved photo
        Storage::disk(CatalogueMediaService::DISK)->assertExists($origPath);
        $this->assertSame($origPath, $agronomist->fresh()->photo_path);

        // 11a. Replace existing photo and save -> cleans up old file after commit
        $replacedPhoto = UploadedFile::fake()->image('replaced_agro.jpg', 200, 200);
        Livewire::actingAs($this->admin)
            ->test(AgronomistForm::class, ['agronomist' => $agronomist])
            ->assertSee('Saved Photo')
            ->set('photoUpload', $replacedPhoto)
            ->assertSee('New Selection')
            ->call('save')
            ->assertHasNoErrors();

        $replacedPath = $agronomist->fresh()->photo_path;
        $this->assertNotNull($replacedPath);
        $this->assertNotSame($origPath, $replacedPath);
        Storage::disk(CatalogueMediaService::DISK)->assertMissing($origPath);
        Storage::disk(CatalogueMediaService::DISK)->assertExists($replacedPath);

        // 11b. Confirmed removal cleans up file after commit
        Livewire::actingAs($this->admin)
            ->test(AgronomistForm::class, ['agronomist' => $agronomist->fresh()])
            ->call('removePhoto')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($agronomist->fresh()->photo_path);
        Storage::disk(CatalogueMediaService::DISK)->assertMissing($replacedPath);
    }

    public function test_validation_and_database_failures_preserve_existing_saved_images(): void
    {
        $origAgroPhoto = UploadedFile::fake()->image('orig_agro.jpg', 200, 200);
        $agrService = app(AgronomistService::class);
        $storedAgro = app(CatalogueMediaService::class)->storeImage($origAgroPhoto, CatalogueMediaService::DIRECTORY_AGRONOMISTS, 'photoUpload');
        $agronomist = $agrService->create($this->admin, ['name' => 'Dr. Safe', 'qualification' => 'Ph.D.'], [
            'path' => $storedAgro['path'],
            'original_name' => $storedAgro['original_name'],
        ]);

        // 8. Validation failure (invalid PDF as photoUpload) preserves existing saved photo
        $invalidFile = UploadedFile::fake()->create('bad.pdf', 100, 'application/pdf');
        Livewire::actingAs($this->admin)
            ->test(AgronomistForm::class, ['agronomist' => $agronomist])
            ->set('photoUpload', $invalidFile)
            ->assertHasErrors(['photoUpload'])
            ->assertSee('Saved Photo');

        Storage::disk(CatalogueMediaService::DISK)->assertExists($storedAgro['path']);

        // Validation failure on save (missing name) while new photo & pending highlight removal
        $newPhoto = UploadedFile::fake()->image('new_agro.jpg', 200, 200);
        Livewire::actingAs($this->admin)
            ->test(AgronomistForm::class, ['agronomist' => $agronomist])
            ->set('name', '')
            ->set('photoUpload', $newPhoto)
            ->call('save')
            ->assertHasErrors(['name']);

        Storage::disk(CatalogueMediaService::DISK)->assertExists($storedAgro['path']);
        $this->assertSame($storedAgro['path'], $agronomist->fresh()->photo_path);

        // 9. Database save failure preserves existing saved image and cleans up newly stored file
        $mockAgrService = Mockery::mock(AgronomistService::class);
        $mockAgrService->shouldReceive('update')->once()->andThrow(new \RuntimeException('Simulated DB failure'));
        $mockAgrService->shouldReceive('allReferencedPhotoPaths')->andReturn([$storedAgro['path']]);
        $this->app->instance(AgronomistService::class, $mockAgrService);

        $beforeFiles = Storage::disk(CatalogueMediaService::DISK)->allFiles(CatalogueMediaService::DIRECTORY_AGRONOMISTS);

        try {
            Livewire::actingAs($this->admin)
                ->test(AgronomistForm::class, ['agronomist' => $agronomist])
                ->set('photoUpload', UploadedFile::fake()->image('fail_agro.jpg', 200, 200))
                ->call('save');
            $this->fail('Expected RuntimeException on simulated DB failure.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $afterFiles = Storage::disk(CatalogueMediaService::DISK)->allFiles(CatalogueMediaService::DIRECTORY_AGRONOMISTS);
        $this->assertSame($beforeFiles, $afterFiles);
        Storage::disk(CatalogueMediaService::DISK)->assertExists($storedAgro['path']);

        // 9b. Database save failure on ProductForm preserves existing highlight icon
        $origIcon = UploadedFile::fake()->image('orig_hl.png', 100, 100);
        $storedHl = app(CatalogueMediaService::class)->storeImage($origIcon, CatalogueMediaService::DIRECTORY_HIGHLIGHTS, 'highlights.0.icon');
        $product = app(ProductService::class)->create($this->admin, [
            'name' => 'Safe Product',
            'sku' => 'NB-SAFE-1',
            'category_id' => $this->category->id,
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram->value,
            'selling_price_paise' => 5000,
            'actual_price_paise' => 6000,
            'highlights' => [[
                'title' => 'Safe Highlight',
                'description' => 'Desc',
                'icon_path' => $storedHl['path'],
                'icon_original_name' => $storedHl['original_name'],
                'is_active' => true,
            ]],
        ]);

        $mockProdService = Mockery::mock(ProductService::class);
        $mockProdService->shouldReceive('update')->once()->andThrow(new \RuntimeException('Simulated Product DB failure'));
        $mockProdService->shouldReceive('allReferencedImagePaths')->andReturn([$storedHl['path']]);
        $this->app->instance(ProductService::class, $mockProdService);

        $beforeHlFiles = Storage::disk(CatalogueMediaService::DISK)->allFiles(CatalogueMediaService::DIRECTORY_HIGHLIGHTS);

        try {
            Livewire::actingAs($this->admin)
                ->test(ProductForm::class, ['product' => $product])
                ->set('highlightIconUploads.0', UploadedFile::fake()->image('fail_hl.png', 100, 100))
                ->call('save');
            $this->fail('Expected RuntimeException on simulated Product DB failure.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $afterHlFiles = Storage::disk(CatalogueMediaService::DISK)->allFiles(CatalogueMediaService::DIRECTORY_HIGHLIGHTS);
        $this->assertSame($beforeHlFiles, $afterHlFiles);
        Storage::disk(CatalogueMediaService::DISK)->assertExists($storedHl['path']);
    }
}
