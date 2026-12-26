<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\ProductVerificationStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Agronomist;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVerification;
use App\Models\User;
use App\Services\CatalogueMediaService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AgronomistPhotoUrlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_photo_url_and_media_routes_work_end_to_end_on_real_disk(): void
    {
        config(['app.url' => 'https://tunnel-host.example.com']);
        URL::forceRootUrl('https://tunnel-host.example.com');

        $media = app(CatalogueMediaService::class);
        $stored = $media->storeImage(
            UploadedFile::fake()->image('agronomist-test.png', 120, 120),
            CatalogueMediaService::DIRECTORY_AGRONOMISTS,
        );
        $path = $stored['path'];

        try {
            $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
            $admin->assignRole(AdminRole::Admin->value);

            $withPhoto = Agronomist::create([
                'agronomist_code' => 'AGR-REAL-1',
                'name' => 'Vidhya Real',
                'qualification' => 'Ph.D. Agronomy',
                'photo_disk' => CatalogueMediaService::DISK,
                'photo_path' => $path,
                'is_active' => true,
            ]);

            $noPhoto = Agronomist::create([
                'agronomist_code' => 'AGR-REAL-2',
                'name' => 'Rekha Empty',
                'qualification' => 'M.Sc. Horticulture',
                'photo_disk' => null,
                'photo_path' => null,
                'is_active' => true,
            ]);

            $category = Category::create([
                'parent_id' => null,
                'depth' => 0,
                'name' => 'Test Cat',
                'slug' => 'agro-photo-cat',
                'display_order' => 1,
                'is_active' => true,
            ]);

            $product = Product::create([
                'category_id' => $category->id,
                'sku' => 'AGR-PROD-1',
                'name' => 'Test Produce',
                'slug' => 'agro-photo-produce',
                'short_description' => 'Fresh',
                'description' => 'Fresh produce.',
                'shelf_life' => '3 days',
                'unit_quantity' => '0.500',
                'unit_of_measure' => UnitOfMeasure::Kilogram,
                'selling_price_paise' => 2500,
                'actual_price_paise' => 3000,
                'is_active' => true,
            ]);

            ProductVerification::create([
                'product_id' => $product->id,
                'agronomist_id' => $withPhoto->id,
                'status' => ProductVerificationStatus::ApprovedByAdmin,
                'is_current' => true,
                'verified_at' => now(),
            ]);

            $adminUrl = $withPhoto->photo_url;
            $storefrontUrl = $withPhoto->photoUrlFor('storefront.catalogue.media');

            $this->assertNotNull($adminUrl);
            $this->assertSame('/admin/catalogue-media/'.$path, $adminUrl);
            $this->assertStringNotContainsString('tunnel-host.example.com', $adminUrl);
            $this->assertSame('/storefront/catalogue-media/'.$path, $storefrontUrl);
            $this->assertNull($noPhoto->photo_url);

            // Admin route serves the file with an image content type
            $adminMedia = $this->actingAs($admin)->get($adminUrl);
            $adminMedia->assertOk();
            $this->assertStringStartsWith('image/', (string) $adminMedia->headers->get('Content-Type'));

            // Admin list renders <img> for Vidhya and placeholder (no extra img) for Rekha
            $listResponse = $this->actingAs($admin)->get(route('admin.agronomists.index'));
            $listResponse->assertOk()
                ->assertSee('src="'.$adminUrl.'"', false)
                ->assertSee('console.warn(', false)
                ->assertSee('Vidhya Real')
                ->assertSee('Rekha Empty')
                ->assertSee('<svg', false);
            $this->assertSame(1, substr_count($listResponse->getContent(), 'src="/admin/catalogue-media/'));

            // Storefront route serves the file with an image content type to guests
            auth()->logout();
            $sfMedia = $this->get($storefrontUrl);
            $sfMedia->assertOk();
            $this->assertStringStartsWith('image/', (string) $sfMedia->headers->get('Content-Type'));
        } finally {
            URL::forceRootUrl(null);
            Storage::disk(CatalogueMediaService::DISK)->delete($path);
        }
    }
}
