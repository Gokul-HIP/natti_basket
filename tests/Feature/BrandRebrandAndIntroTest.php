<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Models\User;
use App\Services\BrandSettings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class BrandRebrandAndIntroTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seed(RoleSeeder::class);
        brand()->clearCache();
    }

    public function test_logo_intro_only_renders_on_home_with_uploaded_logo_and_intro_enabled(): void
    {
        // Without logo -> no intro overlay
        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('Naati Fresh')
            ->assertDontSee('id="nf-logo-intro"', false);

        // Upload logo with intro enabled -> intro renders on Home, NOT on Cart/Login
        $admin = User::factory()->create();
        $admin->assignRole(AdminRole::Admin->value);
        $logo = UploadedFile::fake()->image('brand.png', 1000, 500);
        app(BrandSettings::class)->update($admin, 'Naati Fresh', $logo, false, true);

        $logoUrl = (string) brand()->logoUrl();

        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertSee('id="nf-logo-intro"', false)
            ->assertSee($logoUrl, false)
            ->assertSee('og:site_name', false);

        $this->get(route('storefront.cart'))
            ->assertOk()
            ->assertSee('Naati Fresh')
            ->assertDontSee('id="nf-logo-intro"', false);

        // Disable intro -> no longer renders on Home
        app(BrandSettings::class)->update($admin, 'Naati Fresh', null, false, false);
        $this->get(route('storefront.home'))
            ->assertOk()
            ->assertDontSee('id="nf-logo-intro"', false);
    }

    public function test_admin_sidebar_and_login_display_configured_brand_name_and_logo(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(AdminRole::Admin->value);
        $logo = UploadedFile::fake()->image('admin-brand.png', 800, 400);
        app(BrandSettings::class)->update($admin, 'Naati Fresh', $logo, false, true);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Naati Fresh')
            ->assertSee(basename((string) brand()->logoPath()));

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Naati Fresh')
            ->assertSee((string) brand()->logoUrl(), false);
    }

    public function test_no_legacy_naati_basket_brand_strings_remain_in_views_lang_or_config(): void
    {
        $paths = [
            resource_path('views'),
            base_path('lang'),
            config_path(),
        ];

        $violations = [];
        foreach ($paths as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
            foreach ($it as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $path = $file->getPathname();
                $lines = file($path) ?: [];
                foreach ($lines as $idx => $line) {
                    // Product/basket testimonial in Home page is a product name ("The Family Naati Basket")
                    if (str_ends_with($path, 'home.blade.php') && str_contains($line, 'Family Naati Basket')) {
                        continue;
                    }
                    // Preserve env key NAATIBASKET_TERMS_VERSION per rule
                    if (str_ends_with($path, 'naatibasket.php') && str_contains($line, 'NAATIBASKET_TERMS_VERSION')) {
                        continue;
                    }
                    if (preg_match('/naati\s?basket/i', $line)) {
                        $violations[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $path).':'.($idx + 1).': '.trim($line);
                    }
                }
            }
        }

        $this->assertSame([], $violations, "Legacy Naati Basket brand strings found:\n".implode("\n", $violations));
    }
}
