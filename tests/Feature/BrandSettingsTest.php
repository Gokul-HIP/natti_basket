<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Livewire\Admin\Settings\Index as SettingsIndex;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\BrandSettings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BrandSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $viewerOnly;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seed(RoleSeeder::class);
        brand()->clearCache();

        $this->admin = User::factory()->create();
        $this->admin->assignRole(AdminRole::Admin->value);

        $this->viewerOnly = User::factory()->create();
        $this->viewerOnly->assignRole(AdminRole::OrderManager->value);
    }

    public function test_brand_logo_upload_ok_and_persists_name_and_intro_toggle(): void
    {
        $logo = UploadedFile::fake()->image('naati-fresh-logo.png', 1000, 500);

        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('brandName', 'Naati Fresh')
            ->set('brandLogoUpload', $logo)
            ->call('toggleBrandIntro')
            ->call('saveBrandSettings')
            ->assertHasNoErrors();

        brand()->clearCache();
        $this->assertSame('Naati Fresh', brand()->name());
        $this->assertTrue(brand()->hasLogo());
        $this->assertFalse(brand()->introEnabled());
        $this->assertStringContainsString('?v=', (string) brand()->logoUrl());

        Storage::disk('public')->assertExists((string) brand()->logoPath());

        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'brand.updated']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'brand.logo_uploaded']);
    }

    public function test_brand_logo_rejects_wrong_file_type_svg_and_too_small_width(): void
    {
        // Wrong file type (PDF)
        $pdf = UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf');
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('brandLogoUpload', $pdf)
            ->assertHasErrors(['brandLogoUpload']);

        // SVG rejected
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('brandLogoUpload', $svg)
            ->assertHasErrors(['brandLogoUpload']);

        // Too small (< 600px wide)
        $small = UploadedFile::fake()->image('small-logo.png', 300, 150);
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('brandLogoUpload', $small)
            ->assertHasErrors(['brandLogoUpload']);

        $this->assertFalse(brand()->hasLogo());
    }

    public function test_replace_deletes_old_logo_and_remove_falls_back_cleanly(): void
    {
        $first = UploadedFile::fake()->image('first.png', 800, 400);
        app(BrandSettings::class)->update($this->admin, 'Naati Fresh', $first, false, true);
        $firstPath = (string) brand()->logoPath();
        Storage::disk('public')->assertExists($firstPath);

        $second = UploadedFile::fake()->image('second.webp', 900, 450);
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->set('brandLogoUpload', $second)
            ->call('saveBrandSettings')
            ->assertHasNoErrors();

        $secondPath = (string) brand()->logoPath();
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        // Remove logo falls back cleanly
        Livewire::actingAs($this->admin)
            ->test(SettingsIndex::class)
            ->call('removeBrandLogoAction')
            ->call('saveBrandSettings')
            ->assertHasNoErrors();

        $this->assertFalse(brand()->hasLogo());
        $this->assertNull(brand()->logoUrl());
        Storage::disk('public')->assertMissing($secondPath);
        $this->assertTrue(AdminAuditLog::query()->where('action', 'brand.logo_removed')->exists());
    }

    public function test_unauthorized_user_cannot_update_brand_settings(): void
    {
        $this->actingAs($this->viewerOnly)
            ->get(route('admin.settings.index'))
            ->assertForbidden();

        try {
            app(BrandSettings::class)->update($this->viewerOnly, 'Hacked Brand');
            $this->fail('Expected HTTP 403 for unauthorized brand update.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_uploaded_square_logo_creates_trimmed_copy_and_preserves_original(): void
    {
        $img = imagecreatetruecolor(1000, 1000);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefilledrectangle($img, 0, 0, 1000, 1000, $transparent);
        $green = imagecolorallocate($img, 20, 83, 45);
        // 300x150 coloured block (2:1 aspect ratio) in the middle
        imagefilledrectangle($img, 350, 425, 649, 574, $green);

        $tmp = tempnam(sys_get_temp_dir(), 'brand_trim_').'.png';
        imagepng($img, $tmp);
        imagedestroy($img);

        $upload = new UploadedFile($tmp, 'square-logo.png', 'image/png', null, true);
        $service = app(BrandSettings::class);
        $service->update($this->admin, 'Naati Fresh', $upload, false, true);
        @unlink($tmp);

        $logoPath = (string) $service->logoPath();
        $trimPath = $service->trimmedPath($logoPath);

        Storage::disk('public')->assertExists($logoPath);
        Storage::disk('public')->assertExists($trimPath);

        [$origW, $origH] = getimagesizefromstring((string) Storage::disk('public')->get($logoPath));
        [$trimW, $trimH] = getimagesizefromstring((string) Storage::disk('public')->get($trimPath));

        $this->assertSame(1000, $origW);
        $this->assertSame(1000, $origH);
        $this->assertLessThan(400, $trimW);
        $this->assertLessThan(250, $trimH);
        $this->assertEqualsWithDelta(2.0, $trimW / $trimH, 0.15);
        $this->assertStringContainsString($trimPath, (string) $service->logoUrl());
    }
}
