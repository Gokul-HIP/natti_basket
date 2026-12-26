<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Livewire\Admin\Blogs\Form as BlogForm;
use App\Livewire\Admin\Blogs\Index as BlogsIndex;
use App\Livewire\Storefront\BlogShow;
use App\Models\AdminAuditLog;
use App\Models\Blog;
use App\Models\BlogImage;
use App\Models\User;
use App\Services\BlogService;
use App\Services\CatalogueMediaService;
use App\Support\PermissionRegistry;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BlogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake(CatalogueMediaService::DISK);
    }

    private function staff(AdminRole $role): User
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole($role->value);

        return $user;
    }

    private function admin(): User
    {
        return $this->staff(AdminRole::Admin);
    }

    public function test_blog_permissions_are_registered_and_granted_to_admin_only_by_default(): void
    {
        foreach (['blogs.view', 'blogs.create', 'blogs.update', 'blogs.delete'] as $permission) {
            $this->assertContains($permission, PermissionRegistry::allNames());
            $this->assertTrue($this->admin()->can($permission));
            $this->assertFalse($this->staff(AdminRole::AccountsStaff)->can($permission));
        }
    }

    public function test_admin_list_shows_search_status_badges_and_navigation(): void
    {
        $admin = $this->admin();
        Blog::factory()->create(['title' => 'Monsoon greens guide']);
        Blog::factory()->disabled()->create(['title' => 'Draft about millets']);

        $this->actingAs($admin)->get(route('admin.blogs.index'))
            ->assertOk()
            ->assertSee('Monsoon greens guide')
            ->assertSee('Enabled')
            ->assertSee('Disabled')
            ->assertSee(route('admin.blogs.index'), false);

        Livewire::actingAs($admin)->test(BlogsIndex::class)
            ->set('search', 'millets')
            ->assertSee('Draft about millets')
            ->assertDontSee('Monsoon greens guide');
    }

    public function test_admin_can_create_a_blog_with_sanitised_content_and_audit_log(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin)->test(BlogForm::class)
            ->set('title', 'Fresh Start')
            ->set('content', '<p onclick="x()">Hello <script>alert(1)</script><strong>world</strong></p>')
            ->set('is_enabled', true)
            ->call('save')
            ->assertHasNoErrors();

        $blog = Blog::query()->firstOrFail();
        $this->assertSame('fresh-start', $blog->slug);
        $this->assertSame('<p>Hello <strong>world</strong></p>', $blog->content);
        $this->assertTrue($blog->is_enabled);
        $this->assertNotNull($blog->published_at);
        $this->assertSame($admin->id, $blog->created_by);

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'blog.created',
            'subject_type' => Blog::class,
            'subject_id' => $blog->id,
            'actor_id' => $admin->id,
        ]);
    }

    public function test_admin_can_edit_a_blog_and_changes_are_audited(): void
    {
        $admin = $this->admin();
        $blog = Blog::factory()->create(['title' => 'Old', 'slug' => 'old']);

        Livewire::actingAs($admin)->test(BlogForm::class, ['blog' => $blog])
            ->set('title', 'New title')
            ->set('slug', 'new-title')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('new-title', $blog->fresh()->slug);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'blog.updated', 'subject_id' => $blog->id]);
    }

    public function test_slug_must_be_unique_and_well_formed(): void
    {
        $admin = $this->admin();
        Blog::factory()->create(['slug' => 'taken']);

        Livewire::actingAs($admin)->test(BlogForm::class)
            ->set('title', 'Another')
            ->set('slug', 'taken')
            ->set('content', '<p>Body</p>')
            ->call('save')
            ->assertHasErrors(['slug']);

        Livewire::actingAs($admin)->test(BlogForm::class)
            ->set('title', 'Another')
            ->set('slug', 'Not A Slug!')
            ->set('content', '<p>Body</p>')
            ->call('save')
            ->assertHasErrors(['slug']);

        $this->assertSame(1, Blog::query()->count());
    }

    public function test_content_and_title_are_required(): void
    {
        Livewire::actingAs($this->admin())->test(BlogForm::class)
            ->set('title', '')
            ->set('content', '<script>alert(1)</script>')
            ->call('save')
            ->assertHasErrors(['title']);

        Livewire::actingAs($this->admin())->test(BlogForm::class)
            ->set('title', 'Only title')
            ->set('content', '<script>alert(1)</script>')
            ->call('save')
            ->assertHasErrors(['content']);
    }

    public function test_toggle_enables_and_disables_with_audit_and_storefront_effect(): void
    {
        $admin = $this->admin();
        $blog = Blog::factory()->disabled()->create(['published_at' => null, 'title' => 'Toggle me', 'slug' => 'toggle-me']);

        $this->get('/blog/toggle-me')->assertNotFound();

        Livewire::actingAs($admin)->test(BlogsIndex::class)->call('toggle', $blog->id);
        $this->assertTrue($blog->fresh()->is_enabled);
        $this->assertNotNull($blog->fresh()->published_at);
        $this->get('/blog/toggle-me')->assertOk()->assertSee('Toggle me');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'blog.enabled', 'subject_id' => $blog->id]);

        Livewire::actingAs($admin)->test(BlogsIndex::class)->call('toggle', $blog->id);
        $this->assertFalse($blog->fresh()->is_enabled);
        $this->get('/blog/toggle-me')->assertNotFound();
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'blog.disabled', 'subject_id' => $blog->id]);
    }

    public function test_admin_can_delete_a_blog_and_its_image(): void
    {
        $admin = $this->admin();
        $path = CatalogueMediaService::DIRECTORY_BLOGS.'/del.jpg';
        Storage::disk(CatalogueMediaService::DISK)->put($path, 'img');
        $blog = Blog::factory()->create();
        BlogImage::factory()->primary()->create(['blog_id' => $blog->id, 'path' => $path]);

        Livewire::actingAs($admin)->test(BlogsIndex::class)->call('delete', $blog->id);

        $this->assertDatabaseMissing('blogs', ['id' => $blog->id]);
        Storage::disk(CatalogueMediaService::DISK)->assertMissing($path);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'blog.deleted', 'subject_id' => $blog->id]);
    }

    public function test_permissions_are_enforced_for_each_action(): void
    {
        $blog = Blog::factory()->create();
        $accounts = $this->staff(AdminRole::AccountsStaff);

        $this->actingAs($accounts)->get(route('admin.blogs.index'))->assertForbidden();
        $this->actingAs($accounts)->get(route('admin.blogs.preview', $blog))->assertForbidden();
        $this->actingAs($accounts)->get(route('admin.blogs.create'))->assertForbidden();

        $viewer = User::factory()->create(['account_status' => AccountStatus::Active]);
        $viewer->givePermissionTo(['dashboard.view', 'blogs.view']);

        $this->actingAs($viewer)->get(route('admin.blogs.index'))->assertOk();
        $this->actingAs($viewer)->get(route('admin.blogs.create'))->assertForbidden();
        $this->actingAs($viewer)->get(route('admin.blogs.edit', $blog))->assertForbidden();

        $this->expectException(AuthorizationException::class);
        app(BlogService::class)->delete($viewer, $blog);
    }

    public function test_viewer_cannot_toggle_or_delete_through_the_service(): void
    {
        $blog = Blog::factory()->create();
        $viewer = User::factory()->create(['account_status' => AccountStatus::Active]);
        $viewer->givePermissionTo(['dashboard.view', 'blogs.view']);

        try {
            app(BlogService::class)->setEnabled($viewer, $blog, false);
            $this->fail('Toggle should be forbidden.');
        } catch (AuthorizationException) {
            $this->assertTrue($blog->fresh()->is_enabled);
        }

        $this->assertSame(1, Blog::query()->count());
        $this->assertSame(0, AdminAuditLog::query()->where('action', 'like', 'blog.%')->count());
    }

    public function test_customers_cannot_reach_admin_blog_pages(): void
    {
        $customer = User::factory()->create(['account_status' => AccountStatus::Active]);
        $blog = Blog::factory()->create();

        $this->actingAs($customer)->get(route('admin.blogs.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.blogs.preview', $blog))->assertForbidden();
    }

    public function test_guests_are_redirected_from_admin_blog_pages(): void
    {
        $blog = Blog::factory()->create();

        $this->get(route('admin.blogs.index'))->assertRedirect();
        $this->get(route('admin.blogs.preview', $blog))->assertRedirect();
    }

    public function test_admin_preview_works_for_disabled_blogs_but_shoppers_get_404(): void
    {
        $admin = $this->admin();
        $blog = Blog::factory()->disabled()->create(['title' => 'Secret plans', 'slug' => 'secret-plans', 'content' => '<p>Hidden body text</p>']);

        $this->actingAs($admin)->get(route('admin.blogs.preview', $blog))
            ->assertOk()
            ->assertSee('Secret plans')
            ->assertSee('Hidden body text', false)
            ->assertSee('not visible to shoppers')
            ->assertSee('noindex', false);

        auth()->logout();
        $this->get('/blog/secret-plans')->assertNotFound();
    }

    public function test_disabled_scheduled_and_missing_blogs_return_404_without_leaking_content(): void
    {
        Blog::factory()->disabled()->create(['title' => 'Zebra disabled', 'slug' => 'zebra-disabled', 'content' => '<p>LEAKY-DISABLED-BODY</p>']);
        Blog::factory()->scheduled()->create(['title' => 'Zebra scheduled', 'slug' => 'zebra-scheduled', 'content' => '<p>LEAKY-SCHEDULED-BODY</p>']);

        foreach (['zebra-disabled', 'zebra-scheduled', 'does-not-exist'] as $slug) {
            $response = $this->get('/blog/'.$slug);
            $response->assertNotFound();
            $response->assertDontSee('LEAKY', false);
            $response->assertDontSee('Zebra', false);
            $response->assertDontSee('wire:snapshot', false);
        }

        $list = $this->get('/blog')->assertOk();
        $list->assertDontSee('Zebra disabled')->assertDontSee('Zebra scheduled')->assertDontSee('LEAKY', false);
    }

    public function test_livewire_endpoint_cannot_reach_a_disabled_blog_by_changing_the_slug(): void
    {
        $visible = Blog::factory()->create(['slug' => 'public-post']);
        Blog::factory()->disabled()->create(['slug' => 'private-post', 'title' => 'Private title']);

        $component = Livewire::test(BlogShow::class, ['slug' => $visible->slug])
            ->assertOk();

        $this->assertStringNotContainsString('Private title', json_encode($component->snapshot ?? []));

        $component->set('slug', 'private-post')->assertNotFound();
    }

    public function test_blog_index_lists_enabled_blogs_newest_first_and_paginates(): void
    {
        for ($i = 1; $i <= 11; $i++) {
            Blog::factory()->create([
                'title' => 'Story number '.$i,
                'slug' => 'story-'.$i,
                'published_at' => now()->subDays(20 - $i),
            ]);
        }
        Blog::factory()->disabled()->create(['title' => 'Hidden story']);

        $page1 = $this->get('/blog')->assertOk();
        $page1->assertSeeInOrder(['Story number 11', 'Story number 10', 'Story number 3']);
        $page1->assertDontSee('Story number 2<', false);
        $page1->assertDontSee('Hidden story');
        $page1->assertSee('Page 1 of 2');

        $this->get('/blog?page=2')->assertOk()
            ->assertSee('Story number 2')
            ->assertSee('Story number 1')
            ->assertDontSee('Story number 11');
    }

    public function test_blog_index_shows_image_title_excerpt_and_placeholder(): void
    {
        $path = CatalogueMediaService::DIRECTORY_BLOGS.'/cover.jpg';
        Storage::disk(CatalogueMediaService::DISK)->put($path, 'img');
        $withCover = Blog::factory()->create([
            'title' => 'With cover',
            'slug' => 'with-cover',
            'content' => '<p>An excerpt about <strong>kale</strong>.</p>',
        ]);
        $image = BlogImage::factory()->primary()->create(['blog_id' => $withCover->id, 'path' => $path]);
        Blog::factory()->create(['title' => 'Plain one', 'slug' => 'plain-one']);

        $response = $this->get('/blog')->assertOk();
        $response->assertSee('With cover')
            ->assertSee('An excerpt about kale.')
            ->assertSee(route('storefront.blog.image', ['image' => $image->id], false), false)
            ->assertSee('blog-card__placeholder', false);
    }

    public function test_article_page_renders_only_sanitised_html_with_noopener_links(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin)->test(BlogForm::class)
            ->set('title', 'Safe article')
            ->set('content', '<p>Hi <a href="https://example.com" onclick="evil()" target="_blank">link</a></p><img src="javascript:alert(1)" onerror="x()"><script>window.pwn=1</script><h2 style="color:red">Head</h2>')
            ->set('is_enabled', true)
            ->call('save')
            ->assertHasNoErrors();

        auth()->logout();

        $response = $this->get('/blog/safe-article')->assertOk();
        $response->assertSee('rel="noopener"', false)
            ->assertDontSee('window.pwn', false)
            ->assertDontSee('onclick', false)
            ->assertDontSee('onerror', false)
            ->assertDontSee('javascript:', false)
            ->assertDontSee('style="color:red"', false)
            ->assertSee('<h2>Head</h2>', false);
    }

    public function test_latest_blog_is_in_the_top_navigation_next_to_home(): void
    {
        foreach (['public', 'resources'] as $root) {
            $path = $root === 'public'
                ? public_path('storefront/js/home-nav.js')
                : resource_path('storefront/js/home-nav.js');
            $source = (string) file_get_contents($path);

            $homePos = strpos($source, 'name: "Home"');
            $blogPos = strpos($source, 'name: "Latest Blog"');
            $vegPos = strpos($source, 'name: "Vegetables"');

            $this->assertNotFalse($blogPos, "Latest Blog missing in {$root} home-nav.js");
            $this->assertGreaterThan($homePos, $blogPos);
            $this->assertLessThan($vegPos, $blogPos);
            $this->assertStringContainsString('href: "/blog"', $source);
        }

        $this->get('/blog')->assertOk()
            ->assertSee('storefront/js/pages/blog.js', false)
            ->assertSee('storefront/css/blog.css', false);
    }

    public function test_blog_page_scripts_exist_in_both_storefront_trees(): void
    {
        foreach ([public_path('storefront/js/pages/blog.js'), resource_path('storefront/js/pages/blog.js'), public_path('storefront/css/blog.css'), resource_path('storefront/css/blog.css')] as $file) {
            $this->assertFileExists($file);
        }
    }
}
