<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Livewire\Admin\Blogs\Form as BlogForm;
use App\Livewire\Admin\Blogs\Index as BlogsIndex;
use App\Livewire\Storefront\BlogShow;
use App\Models\Blog;
use App\Models\BlogImage;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\CatalogueMediaService;
use App\Services\SystemSettingService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BlogFeatureSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake(CatalogueMediaService::DISK);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(AdminRole::Admin->value);

        return $user;
    }

    private function switchOff(): void
    {
        app(SystemSettingService::class)->updateBlogFeatureEnabled($this->admin(), false);
    }

    public function test_the_feature_is_enabled_by_default_without_any_stored_setting(): void
    {
        $this->assertSame(0, SystemSetting::query()->where('key', SystemSettingService::KEY_BLOG_FEATURE_ENABLED)->count());
        $this->assertTrue(Blog::featureEnabled());
        $this->assertTrue(app(SystemSettingService::class)->isBlogFeatureEnabled());
    }

    public function test_admin_changes_the_switch_from_the_blog_page_and_it_persists_with_audit(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.blogs.index'))
            ->assertOk()
            ->assertSee('data-testid="blog-feature-switch"', false)
            ->assertSee('Blog feature:');

        Livewire::actingAs($admin)->test(BlogsIndex::class)
            ->assertSee('Enabled')
            ->call('toggleFeature');

        $this->assertDatabaseHas('system_settings', ['key' => 'blog_feature_enabled', 'value' => '0', 'updated_by' => $admin->id]);
        $this->assertFalse(Blog::featureEnabled());
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'settings.blog_feature_disabled', 'actor_id' => $admin->id]);

        Livewire::actingAs($admin)->test(BlogsIndex::class)
            ->assertSee('data-testid="blog-feature-off-note"', false)
            ->call('toggleFeature');

        $this->assertDatabaseHas('system_settings', ['key' => 'blog_feature_enabled', 'value' => '1']);
        $this->assertTrue(Blog::featureEnabled());
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'settings.blog_feature_enabled']);
        $this->assertSame(1, SystemSetting::query()->where('key', 'blog_feature_enabled')->count());
    }

    public function test_only_users_with_blog_update_permission_can_change_the_switch(): void
    {
        $viewer = User::factory()->create(['account_status' => AccountStatus::Active]);
        $viewer->givePermissionTo(['dashboard.view', 'blogs.view']);

        Livewire::actingAs($viewer)->test(BlogsIndex::class)
            ->assertDontSee('data-testid="blog-feature-toggle"', false)
            ->call('toggleFeature')
            ->assertForbidden();

        $this->assertTrue(Blog::featureEnabled());
        $this->assertSame(0, SystemSetting::query()->where('key', 'blog_feature_enabled')->count());
    }

    public function test_when_disabled_storefront_blog_pages_and_images_return_404_without_leaking(): void
    {
        $blog = Blog::factory()->create(['title' => 'Unique harvest story', 'slug' => 'harvest', 'content' => '<p>SECRET-BLOG-BODY</p>']);
        $image = BlogImage::factory()->primary()->create(['blog_id' => $blog->id]);
        Storage::disk(CatalogueMediaService::DISK)->put($image->path, 'img');

        $this->get('/blog')->assertOk()->assertSee('Unique harvest story');
        $this->get('/blog/harvest')->assertOk();
        $this->get(route('storefront.blog.image', ['image' => $image->id]))->assertOk();

        $this->switchOff();

        foreach (['/blog', '/blog/harvest', route('storefront.blog.image', ['image' => $image->id])] as $url) {
            $response = $this->get($url);
            $response->assertNotFound();
            $response->assertDontSee('Unique harvest story', false);
            $response->assertDontSee('SECRET-BLOG-BODY', false);
            $response->assertDontSee('wire:snapshot', false);
            $response->assertDontSee('blog-card', false);
        }
    }

    public function test_when_disabled_livewire_updates_cannot_reach_blog_content(): void
    {
        $blog = Blog::factory()->create(['slug' => 'live-one']);

        $component = Livewire::test(BlogShow::class, ['slug' => $blog->slug])->assertOk();

        $this->switchOff();

        $component->call('$refresh')->assertNotFound();
    }

    public function test_the_storefront_flag_that_drives_the_nav_updates_immediately_in_both_directions(): void
    {
        Blog::factory()->create();

        $this->get('/')->assertOk()->assertSee('window.NAATI_FEATURES = {"blog":true}', false);
        $this->get('/blog')->assertOk()->assertSee('window.NAATI_FEATURES = {"blog":true}', false);

        $admin = $this->admin();
        Livewire::actingAs($admin)->test(BlogsIndex::class)->call('toggleFeature');
        auth()->logout();

        $this->get('/')->assertOk()->assertSee('window.NAATI_FEATURES = {"blog":false}', false);

        Livewire::actingAs($admin)->test(BlogsIndex::class)->call('toggleFeature');
        auth()->logout();

        $this->get('/')->assertOk()->assertSee('window.NAATI_FEATURES = {"blog":true}', false);
        $this->get('/blog')->assertOk();
    }

    public function test_the_nav_script_hides_the_blog_item_unless_the_feature_flag_is_true_in_both_trees(): void
    {
        foreach ([public_path('storefront/js'), resource_path('storefront/js')] as $dir) {
            $nav = (string) file_get_contents($dir.'/home-nav.js');
            $layout = (string) file_get_contents($dir.'/layout.js');

            $this->assertStringContainsString('feature: "blog"', $nav);
            $this->assertStringContainsString('HOME_NAV.filter(featureEnabledFor).map(', $layout);
            $this->assertStringContainsString('features[item.feature] === true', $layout);
        }
    }

    public function test_the_storefront_js_trees_are_identical(): void
    {
        $public = public_path('storefront/js');
        $resources = resource_path('storefront/js');

        $hashes = static function (string $dir): array {
            $out = [];
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $out[substr($file->getPathname(), strlen($dir))] = hash_file('sha256', $file->getPathname());
                }
            }
            ksort($out);

            return $out;
        };

        $this->assertSame($hashes($public), $hashes($resources));
    }

    public function test_admin_management_uploads_and_preview_still_work_while_disabled(): void
    {
        $admin = $this->admin();
        $this->switchOff();

        $this->actingAs($admin)->get(route('admin.blogs.index'))->assertOk();

        Livewire::actingAs($admin)->test(BlogForm::class)
            ->set('title', 'Written while off')
            ->set('content', '<p>Draft body</p>')
            ->set('is_enabled', true)
            ->set('featuredUploads', [UploadedFile::fake()->image('c.jpg', 600, 400)])
            ->assertHasNoErrors()
            ->call('save')
            ->assertHasNoErrors();

        $blog = Blog::query()->where('slug', 'written-while-off')->firstOrFail();
        $image = $blog->primaryImage;
        $this->assertNotNull($image);

        $this->actingAs($admin)->get(route('admin.blogs.preview', $blog))
            ->assertOk()
            ->assertSee('Written while off')
            ->assertSee('the Blog feature is switched off')
            ->assertSee($image->adminUrl(), false);
        $this->actingAs($admin)->get($image->adminUrl())->assertOk();

        Livewire::actingAs($admin)->test(BlogsIndex::class)->call('toggle', $blog->id);
        $this->assertFalse($blog->fresh()->is_enabled);
    }

    public function test_switching_never_changes_blog_records(): void
    {
        $enabled = Blog::factory()->create();
        $disabled = Blog::factory()->disabled()->create();
        $scheduled = Blog::factory()->scheduled()->create();
        $before = Blog::query()->orderBy('id')->get(['id', 'is_enabled', 'published_at', 'updated_at'])->toArray();

        $admin = $this->admin();
        Livewire::actingAs($admin)->test(BlogsIndex::class)->call('toggleFeature')->call('toggleFeature');
        $this->switchOff();
        Livewire::actingAs($admin)->test(BlogsIndex::class)->call('toggleFeature');

        $after = Blog::query()->orderBy('id')->get(['id', 'is_enabled', 'published_at', 'updated_at'])->toArray();
        $this->assertSame($before, $after);
        $this->assertTrue($enabled->fresh()->is_enabled);
        $this->assertFalse($disabled->fresh()->is_enabled);
        $this->assertTrue($scheduled->fresh()->published_at->isFuture());
    }

    public function test_public_visibility_needs_global_switch_blog_status_and_a_reached_publish_date(): void
    {
        $blog = Blog::factory()->create(['slug' => 'triple']);
        $this->get('/blog/triple')->assertOk();

        // Global switch off, blog on.
        $this->switchOff();
        $this->get('/blog/triple')->assertNotFound();

        // Global switch on, blog off.
        app(SystemSettingService::class)->updateBlogFeatureEnabled($this->admin(), true);
        $blog->update(['is_enabled' => false]);
        $this->get('/blog/triple')->assertNotFound();

        // Global switch on, blog on, publish date in the future.
        $blog->update(['is_enabled' => true, 'published_at' => now()->addDay()]);
        $this->get('/blog/triple')->assertNotFound();

        // All three satisfied.
        $blog->update(['published_at' => now()->subMinute()]);
        $this->get('/blog/triple')->assertOk();
        $this->assertTrue($blog->fresh()->isVisibleToShoppers());
    }

    public function test_turning_the_switch_back_on_restores_blogs_with_their_own_status(): void
    {
        Blog::factory()->create(['title' => 'Live one', 'slug' => 'live-one']);
        Blog::factory()->disabled()->create(['title' => 'Hidden one', 'slug' => 'hidden-one']);

        $this->switchOff();
        $this->get('/blog')->assertNotFound();

        app(SystemSettingService::class)->updateBlogFeatureEnabled($this->admin(), true);

        $this->get('/blog')->assertOk()->assertSee('Live one')->assertDontSee('Hidden one');
        $this->get('/blog/hidden-one')->assertNotFound();
    }
}
