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
}
