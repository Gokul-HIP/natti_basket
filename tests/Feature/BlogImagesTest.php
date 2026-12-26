<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\BlogImageKind;
use App\Livewire\Admin\Blogs\Form as BlogForm;
use App\Models\Blog;
use App\Models\BlogImage;
use App\Models\User;
use App\Services\BlogService;
use App\Services\CatalogueMediaService;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class BlogImagesTest extends TestCase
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

    private function jpg(string $name = 'cover.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 800, 600);
    }

    private function disk(): Filesystem
    {
        return Storage::disk(CatalogueMediaService::DISK);
    }

    /**
     * @return list<BlogImage>
     */
    private function featured(Blog $blog): array
    {
        return $blog->featuredImages()->get()->all();
    }

    // ---------------------------------------------------------------- A1

    public function test_several_images_can_be_uploaded_previewed_and_saved_with_first_as_primary(): void
    {
        $admin = $this->admin();

        $component = Livewire::actingAs($admin)->test(BlogForm::class)
            ->set('title', 'Gallery post')
            ->set('content', '<p>Body</p>')
            ->set('is_enabled', true)
            ->set('featuredUploads', [$this->jpg('a.jpg'), $this->jpg('b.jpg'), UploadedFile::fake()->image('c.png', 300, 300)])
            ->assertHasNoErrors();

        $this->assertCount(3, $component->get('featuredIds'));
        $pending = BlogImage::query()->whereNull('blog_id')->get();
        $this->assertCount(3, $pending);
        foreach ($pending as $image) {
            $this->assertSame(BlogImageKind::Featured, $image->kind);
            $this->assertSame($admin->id, $image->uploaded_by);
            $this->disk()->assertExists($image->path);
            $this->assertStringStartsWith(CatalogueMediaService::DIRECTORY_BLOGS.'/', $image->path);
        }
        $component->assertSee(route('admin.blogs.images.show', ['image' => $pending->first()->id], false), false);

        $component->call('save')->assertHasNoErrors();

        $blog = Blog::query()->firstOrFail();
        $images = $this->featured($blog);
        $this->assertCount(3, $images);
        $this->assertSame([0, 1, 2], array_map(fn (BlogImage $i): int => $i->sort_order, $images));
        $this->assertSame([true, false, false], array_map(fn (BlogImage $i): bool => $i->is_primary, $images));
        $this->assertSame(0, BlogImage::query()->whereNull('blog_id')->count());
    }

    public function test_primary_can_be_chosen_and_images_reordered_up_and_down(): void
    {
        $admin = $this->admin();
        $blog = Blog::factory()->create();
        $a = BlogImage::factory()->primary()->create(['blog_id' => $blog->id, 'sort_order' => 0]);
        $b = BlogImage::factory()->create(['blog_id' => $blog->id, 'sort_order' => 1]);
        $c = BlogImage::factory()->create(['blog_id' => $blog->id, 'sort_order' => 2]);

        Livewire::actingAs($admin)->test(BlogForm::class, ['blog' => $blog])
            ->assertSet('featuredIds', [$a->id, $b->id, $c->id])
            ->assertSet('primaryImageId', $a->id)
            ->call('moveFeatured', $c->id, 'up')
            ->assertSet('featuredIds', [$a->id, $c->id, $b->id])
            ->call('moveFeatured', $a->id, 'down')
            ->assertSet('featuredIds', [$c->id, $a->id, $b->id])
            ->call('moveFeatured', $c->id, 'up')
            ->assertSet('featuredIds', [$c->id, $a->id, $b->id])
            ->call('makePrimary', $b->id)
            ->call('save')
            ->assertHasNoErrors();

        $ordered = $blog->featuredImages()->get();
        $this->assertSame([$c->id, $a->id, $b->id], $ordered->pluck('id')->all());
        $this->assertSame([$b->id], $ordered->where('is_primary', true)->pluck('id')->all());
    }

    public function test_primary_is_card_image_and_hero_and_others_form_the_gallery(): void
    {
        $blog = Blog::factory()->create(['title' => 'Gallery', 'slug' => 'gallery']);
        $first = BlogImage::factory()->create(['blog_id' => $blog->id, 'sort_order' => 0]);
        $primary = BlogImage::factory()->primary()->create(['blog_id' => $blog->id, 'sort_order' => 1]);
        $third = BlogImage::factory()->create(['blog_id' => $blog->id, 'sort_order' => 2]);

        $card = $this->get('/blog')->assertOk();
        $card->assertSee(route('storefront.blog.image', ['image' => $primary->id], false), false)
            ->assertDontSee(route('storefront.blog.image', ['image' => $first->id], false), false);

        $detail = $this->get('/blog/gallery')->assertOk();
        $detail->assertSee('data-testid="blog-hero"', false)
            ->assertSee('data-testid="blog-gallery"', false)
            ->assertSee(route('storefront.blog.image', ['image' => $primary->id], false), false)
            ->assertSee(route('storefront.blog.image', ['image' => $first->id], false), false)
            ->assertSee(route('storefront.blog.image', ['image' => $third->id], false), false);
    }

    public function test_images_removed_before_saving_are_deleted_immediately(): void
    {
        $admin = $this->admin();

        $component = Livewire::actingAs($admin)->test(BlogForm::class)
            ->set('featuredUploads', [$this->jpg('a.jpg'), $this->jpg('b.jpg')]);

        [$firstId, $secondId] = $component->get('featuredIds');
        $firstPath = BlogImage::query()->findOrFail($firstId)->path;

        $component->call('removeFeatured', $firstId)
            ->assertSet('featuredIds', [$secondId])
            ->assertSet('primaryImageId', $secondId);

        $this->assertDatabaseMissing('blog_images', ['id' => $firstId]);
        $this->disk()->assertMissing($firstPath);
        $this->assertDatabaseHas('blog_images', ['id' => $secondId]);
    }

    public function test_saved_images_are_removed_only_when_the_blog_is_saved(): void
    {
        $admin = $this->admin();
        $blog = Blog::factory()->create();
        $path = CatalogueMediaService::DIRECTORY_BLOGS.'/saved.jpg';
        $this->disk()->put($path, 'img');
        $a = BlogImage::factory()->primary()->create(['blog_id' => $blog->id, 'path' => $path]);
        $b = BlogImage::factory()->create(['blog_id' => $blog->id, 'sort_order' => 1]);

        $component = Livewire::actingAs($admin)->test(BlogForm::class, ['blog' => $blog])
            ->call('removeFeatured', $a->id)
            ->assertSet('featuredIds', [$b->id])
            ->assertSet('primaryImageId', $b->id);

        $this->assertDatabaseHas('blog_images', ['id' => $a->id]);
        $this->disk()->assertExists($path);

        $component->call('save')->assertHasNoErrors();

        $this->assertDatabaseMissing('blog_images', ['id' => $a->id]);
        $this->disk()->assertMissing($path);
        $this->assertTrue($b->fresh()->is_primary);
    }

    public function test_a_file_is_kept_while_another_row_still_references_it(): void
    {
        $admin = $this->admin();
        $path = CatalogueMediaService::DIRECTORY_BLOGS.'/shared.jpg';
        $this->disk()->put($path, 'img');
        $blog = Blog::factory()->create();
        $other = Blog::factory()->create();
        $mine = BlogImage::factory()->primary()->create(['blog_id' => $blog->id, 'path' => $path]);
        BlogImage::factory()->primary()->create(['blog_id' => $other->id, 'path' => $path]);

        Livewire::actingAs($admin)->test(BlogForm::class, ['blog' => $blog])
            ->call('removeFeatured', $mine->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('blog_images', ['id' => $mine->id]);
        $this->disk()->assertExists($path);
    }

    public function test_old_single_image_blogs_are_copied_in_as_primary_and_keep_working(): void
    {
        $path = CatalogueMediaService::DIRECTORY_BLOGS.'/legacy.jpg';
        $this->disk()->put($path, 'img');
        $blogId = DB::table('blogs')->insertGetId([
            'title' => 'Legacy',
            'slug' => 'legacy',
            'content' => '<p>Old post</p>',
            'featured_image_disk' => 'local',
            'featured_image_path' => $path,
            'featured_image_original_name' => 'legacy.jpg',
            'is_enabled' => true,
            'published_at' => now()->subDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('blogs')->insert([
            'title' => 'No image', 'slug' => 'no-image', 'content' => '<p>x</p>', 'is_enabled' => true,
            'published_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_21_104110_create_blog_images_table.php');
        $migration->copyLegacyFeaturedImages();
        $migration->copyLegacyFeaturedImages();

        $this->assertSame(1, BlogImage::query()->count());
        $image = BlogImage::query()->firstOrFail();
        $this->assertSame($blogId, $image->blog_id);
        $this->assertTrue($image->is_primary);
        $this->assertSame(BlogImageKind::Featured, $image->kind);
        $this->assertSame($path, $image->path);
        $this->assertSame('legacy.jpg', $image->original_name);

        $this->get('/blog')->assertOk()->assertSee(route('storefront.blog.image', ['image' => $image->id], false), false);
        $this->get(route('storefront.blog.image', ['image' => $image->id]))->assertOk();
        $this->get('/blog/legacy')->assertOk()->assertSee('data-testid="blog-hero"', false);
    }

    public function test_invalid_and_oversized_files_are_rejected_without_storing_anything(): void
    {
        $admin = $this->admin();

        foreach ([
            UploadedFile::fake()->createWithContent('photo.png', 'this is not an image at all'),
            UploadedFile::fake()->image('anim.gif', 100, 100),
            UploadedFile::fake()->image('big.jpg', 800, 600)->size(2500),
            UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
        ] as $file) {
            Livewire::actingAs($admin)->test(BlogForm::class)
                ->set('featuredUploads', [$file])
                ->assertHasErrors(['featuredUploads'])
                ->assertSet('featuredIds', []);
        }

        $this->assertSame(0, BlogImage::query()->count());
        $this->assertSame([], $this->disk()->allFiles());
    }

    public function test_a_bad_file_does_not_block_the_good_ones_in_the_same_selection(): void
    {
        $component = Livewire::actingAs($this->admin())->test(BlogForm::class)
            ->set('featuredUploads', [
                UploadedFile::fake()->createWithContent('fake.png', 'nope'),
                $this->jpg('good.jpg'),
            ])
            ->assertHasErrors(['featuredUploads']);

        $this->assertCount(1, $component->get('featuredIds'));
        $this->assertSame(1, BlogImage::query()->count());
    }

    public function test_a_blog_cannot_exceed_the_image_limit(): void
    {
        $uploads = [];
        for ($i = 0; $i < 13; $i++) {
            $uploads[] = $this->jpg("i{$i}.jpg");
        }

        $component = Livewire::actingAs($this->admin())->test(BlogForm::class)
            ->set('featuredUploads', $uploads)
            ->assertHasErrors(['featuredUploads']);

        $this->assertCount(12, $component->get('featuredIds'));
    }

    public function test_images_of_another_blog_cannot_be_removed_or_claimed(): void
    {
        $admin = $this->admin();
        $mine = Blog::factory()->create();
        $theirs = Blog::factory()->create();
        $foreign = BlogImage::factory()->primary()->create(['blog_id' => $theirs->id]);
        $this->disk()->put($foreign->path, 'img');

        Livewire::actingAs($admin)->test(BlogForm::class, ['blog' => $mine])
            ->call('removeFeatured', $foreign->id)
            ->assertSet('featuredIds', []);

        $this->assertDatabaseHas('blog_images', ['id' => $foreign->id, 'blog_id' => $theirs->id]);
        $this->disk()->assertExists($foreign->path);

        Livewire::actingAs($admin)->test(BlogForm::class, ['blog' => $mine])
            ->set('featuredIds', [$foreign->id])
            ->call('save')
            ->assertHasErrors(['featured_ids']);

        $this->assertSame($theirs->id, $foreign->fresh()->blog_id);
        $this->disk()->assertExists($foreign->path);

        $other = $this->admin();
        $pending = BlogImage::factory()->pending()->create(['uploaded_by' => $admin->id]);
        Livewire::actingAs($other)->test(BlogForm::class, ['blog' => $mine])
            ->set('featuredIds', [$pending->id])
            ->call('save')
            ->assertHasErrors(['featured_ids']);
        $this->assertNull($pending->fresh()->blog_id);
    }

    public function test_only_the_uploader_can_discard_a_pending_image(): void
    {
        $service = app(BlogService::class);
        $owner = $this->admin();
        $someoneElse = $this->admin();
        $pending = BlogImage::factory()->pending()->create(['uploaded_by' => $owner->id]);

        $this->assertFalse($service->discardPendingImage($someoneElse, $pending->id));
        $this->assertDatabaseHas('blog_images', ['id' => $pending->id]);

        $saved = BlogImage::factory()->create(['blog_id' => Blog::factory()->create()->id]);
        $this->assertFalse($service->discardPendingImage($owner, $saved->id));
        $this->assertDatabaseHas('blog_images', ['id' => $saved->id]);

        $this->assertTrue($service->discardPendingImage($owner, $pending->id));
        $this->assertDatabaseMissing('blog_images', ['id' => $pending->id]);
    }

    public function test_stale_pending_uploads_are_purged_with_their_files(): void
    {
        $service = app(BlogService::class);
        $admin = $this->admin();
        $path = CatalogueMediaService::DIRECTORY_BLOGS.'/stale.jpg';
        $this->disk()->put($path, 'img');
        $stale = BlogImage::factory()->pending()->create(['uploaded_by' => $admin->id, 'path' => $path]);
        $stale->forceFill(['created_at' => now()->subDays(2)])->save();
        $fresh = BlogImage::factory()->pending()->create(['uploaded_by' => $admin->id]);

        $service->purgeStalePendingImages();

        $this->assertDatabaseMissing('blog_images', ['id' => $stale->id]);
        $this->disk()->assertMissing($path);
        $this->assertDatabaseHas('blog_images', ['id' => $fresh->id]);
    }

    public function test_deleting_a_blog_removes_all_its_images_and_files(): void
    {
        $admin = $this->admin();
        $blog = Blog::factory()->create();
        $paths = [];
        foreach ([BlogImageKind::Featured, BlogImageKind::Content] as $kind) {
            $path = CatalogueMediaService::DIRECTORY_BLOGS.'/'.$kind->value.'.jpg';
            $this->disk()->put($path, 'img');
            BlogImage::factory()->create(['blog_id' => $blog->id, 'kind' => $kind, 'path' => $path]);
            $paths[] = $path;
        }

        app(BlogService::class)->delete($admin, $blog);

        $this->assertSame(0, BlogImage::query()->count());
        foreach ($paths as $path) {
            $this->disk()->assertMissing($path);
        }
    }

    public function test_image_routes_respect_visibility_and_permissions(): void
    {
        $admin = $this->admin();
        $blog = Blog::factory()->create();
        $image = BlogImage::factory()->primary()->create(['blog_id' => $blog->id]);
        $this->disk()->put($image->path, 'img');

        $this->get(route('storefront.blog.image', ['image' => $image->id]))->assertOk();

        $blog->update(['is_enabled' => false]);
        $this->get(route('storefront.blog.image', ['image' => $image->id]))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.blogs.images.show', ['image' => $image->id]))->assertOk();

        $accounts = User::factory()->create(['account_status' => AccountStatus::Active]);
        $accounts->assignRole(AdminRole::AccountsStaff->value);
        $this->actingAs($accounts)->get(route('admin.blogs.images.show', ['image' => $image->id]))->assertForbidden();

        $pending = BlogImage::factory()->pending()->create();
        $this->disk()->put($pending->path, 'img');
        auth()->logout();
        $this->get(route('storefront.blog.image', ['image' => $pending->id]))->assertNotFound();
    }

    // ---------------------------------------------------------------- A2

    private function uploadInline(Testable $component, ?UploadedFile $file = null): array
    {
        $component->set('inlineUpload', $file ?? $this->jpg('inline.jpg'))->call('storeInlineImage');

        return $component->effects['returns'][0];
    }

    public function test_inline_image_upload_returns_an_id_and_admin_url_and_stores_a_content_image(): void
    {
        $admin = $this->admin();
        $component = Livewire::actingAs($admin)->test(BlogForm::class);

        $result = $this->uploadInline($component);

        $this->assertArrayHasKey('id', $result);
        $image = BlogImage::query()->findOrFail($result['id']);
        $this->assertSame(BlogImageKind::Content, $image->kind);
        $this->assertNull($image->blog_id);
        $this->assertSame($admin->id, $image->uploaded_by);
        $this->assertSame($image->adminUrl(), $result['url']);
        $this->disk()->assertExists($image->path);
        $this->assertSame([$image->id], $component->get('sessionContentIds'));
    }

    public function test_invalid_inline_files_return_an_error_and_store_nothing(): void
    {
        $component = Livewire::actingAs($this->admin())->test(BlogForm::class);

        foreach ([
            UploadedFile::fake()->createWithContent('x.png', 'not really an image'),
            UploadedFile::fake()->image('big.jpg', 800, 600)->size(2500),
            UploadedFile::fake()->image('a.gif', 50, 50),
        ] as $file) {
            $result = $this->uploadInline($component, $file);
            $this->assertArrayHasKey('error', $result);
            $this->assertArrayNotHasKey('id', $result);
        }

        $this->assertSame(0, BlogImage::query()->count());
        $this->assertSame([], $this->disk()->allFiles());
    }

    public function test_content_stores_only_the_image_id_and_renders_it_in_position(): void
    {
        $admin = $this->admin();
        $component = Livewire::actingAs($admin)->test(BlogForm::class)->set('title', 'Inline post')->set('is_enabled', true);
        $id = $this->uploadInline($component)['id'];

        $component
            ->set('content', '<p>Before text</p><img data-blog-image="'.$id.'" src="https://evil.test/x.png" onerror="alert(1)" alt="A cat" class="blog-img-full"><p>After text</p>')
            ->call('save')
            ->assertHasNoErrors();

        $blog = Blog::query()->firstOrFail();
        $this->assertSame(
            '<p>Before text</p><img data-blog-image="'.$id.'" alt="A cat" class="blog-img-full"><p>After text</p>',
            $blog->content,
        );
        $this->assertStringNotContainsString('src=', $blog->content);
        $this->assertStringNotContainsString('http', $blog->content);

        $image = BlogImage::query()->findOrFail($id);
        $this->assertSame($blog->id, $image->blog_id);
        $this->assertSame(BlogImageKind::Content, $image->kind);

        auth()->logout();
        $this->get('/blog/inline-post')->assertOk()
            ->assertSeeInOrder(['Before text', route('storefront.blog.image', ['image' => $id], false), 'After text'], false)
            ->assertDontSee('evil.test', false)
            ->assertDontSee('onerror', false)
            ->assertDontSee('data-blog-image', false);
    }

    public function test_several_inline_images_keep_their_order_after_save_and_reopen(): void
    {
        $admin = $this->admin();
        $component = Livewire::actingAs($admin)->test(BlogForm::class)->set('title', 'Many');
        $one = $this->uploadInline($component)['id'];
        $two = $this->uploadInline($component)['id'];
        $three = $this->uploadInline($component)['id'];

        $html = '<p>a</p><img data-blog-image="'.$two.'"><p>b</p><img data-blog-image="'.$three.'" class="blog-img-small"><img data-blog-image="'.$one.'" class="blog-img-medium">';
        $component->set('content', $html)->call('save')->assertHasNoErrors();

        $blog = Blog::query()->firstOrFail();
        $this->assertSame($html, $blog->content);
        $this->assertSame(3, $blog->contentImages()->count());

        $reopened = Livewire::actingAs($admin)->test(BlogForm::class, ['blog' => $blog]);
        $this->assertSame($html, $reopened->get('content'));
        $this->assertSame([$one, $two, $three], array_map('intval', array_keys($blog->contentImageAdminUrls())));
        $this->assertSame(route('admin.blogs.images.show', ['image' => $two], false), $blog->contentImageAdminUrls()[$two]);

        // Move one image and resize another: the new order and class persist.
        $moved = '<p>a</p><p>b</p><img data-blog-image="'.$three.'" class="blog-img-full"><img data-blog-image="'.$two.'"><img data-blog-image="'.$one.'" class="blog-img-medium">';
        $reopened->set('content', $moved)->call('save')->assertHasNoErrors();
        $this->assertSame($moved, $blog->fresh()->content);
    }

    public function test_content_images_no_longer_in_the_html_are_deleted_but_only_for_this_blog(): void
    {
        $admin = $this->admin();
        $blog = Blog::factory()->create(['content' => '<p>x</p>']);
        $keepPath = CatalogueMediaService::DIRECTORY_BLOGS.'/keep.jpg';
        $dropPath = CatalogueMediaService::DIRECTORY_BLOGS.'/drop.jpg';
        $otherPath = CatalogueMediaService::DIRECTORY_BLOGS.'/other.jpg';
        foreach ([$keepPath, $dropPath, $otherPath] as $p) {
            $this->disk()->put($p, 'img');
        }
        $keep = BlogImage::factory()->content()->create(['blog_id' => $blog->id, 'path' => $keepPath]);
        $drop = BlogImage::factory()->content()->create(['blog_id' => $blog->id, 'path' => $dropPath]);
        $otherBlog = Blog::factory()->create();
        $other = BlogImage::factory()->content()->create(['blog_id' => $otherBlog->id, 'path' => $otherPath]);

        Livewire::actingAs($admin)->test(BlogForm::class, ['blog' => $blog])
            ->set('content', '<p>x</p><img data-blog-image="'.$keep->id.'">')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('blog_images', ['id' => $keep->id]);
        $this->assertDatabaseMissing('blog_images', ['id' => $drop->id]);
        $this->disk()->assertExists($keepPath);
        $this->disk()->assertMissing($dropPath);
        $this->assertDatabaseHas('blog_images', ['id' => $other->id, 'blog_id' => $otherBlog->id]);
        $this->disk()->assertExists($otherPath);
    }

    public function test_references_to_other_blogs_or_other_users_images_are_stripped_on_save(): void
    {
        $admin = $this->admin();
        $someoneElse = $this->admin();
        $theirs = BlogImage::factory()->content()->create(['blog_id' => Blog::factory()->create()->id]);
        $pending = BlogImage::factory()->content()->pending()->create(['uploaded_by' => $someoneElse->id]);

        Livewire::actingAs($admin)->test(BlogForm::class)
            ->set('title', 'Strip')
            ->set('content', '<p>Text</p><img data-blog-image="'.$theirs->id.'"><img data-blog-image="'.$pending->id.'"><img data-blog-image="999999">')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('<p>Text</p>', Blog::query()->where('slug', 'strip')->firstOrFail()->content);
        $this->assertNotNull($theirs->fresh()->blog_id);
        $this->assertNull($pending->fresh()->blog_id);
    }

    public function test_unused_inline_uploads_from_the_session_are_cleaned_up_on_save(): void
    {
        $admin = $this->admin();
        $component = Livewire::actingAs($admin)->test(BlogForm::class)->set('title', 'Cleanup');
        $used = $this->uploadInline($component)['id'];
        $unused = $this->uploadInline($component)['id'];
        $unusedPath = BlogImage::query()->findOrFail($unused)->path;

        $component->set('content', '<p>t</p><img data-blog-image="'.$used.'">')->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('blog_images', ['id' => $used]);
        $this->assertDatabaseMissing('blog_images', ['id' => $unused]);
        $this->disk()->assertMissing($unusedPath);
    }

    public function test_missing_inline_images_are_skipped_when_rendering(): void
    {
        $blog = Blog::factory()->create(['title' => 'Skip', 'slug' => 'skip']);
        $image = BlogImage::factory()->content()->create(['blog_id' => $blog->id]);
        $blog->update(['content' => '<p>Top</p><img data-blog-image="'.$image->id.'"><img data-blog-image="424242"><p>Bottom</p>']);

        $html = $blog->fresh()->renderedContent();

        $this->assertStringContainsString('src="'.route('storefront.blog.image', ['image' => $image->id], false).'"', $html);
        $this->assertStringNotContainsString('424242', $html);
        $this->assertStringContainsString('<p>Top</p>', $html);
        $this->assertStringContainsString('<p>Bottom</p>', $html);

        $image->delete();
        $this->assertStringNotContainsString('<img', $blog->fresh()->renderedContent());
        $this->get('/blog/skip')->assertOk()->assertSee('Top')->assertSee('Bottom');
    }

    public function test_editor_offers_a_file_picker_instead_of_an_image_url_prompt(): void
    {
        Livewire::actingAs($this->admin())->test(BlogForm::class)
            ->assertSee('blog-editor-insert-image', false)
            ->assertSee('blog-editor-file', false)
            ->assertSee('Move up')
            ->assertSee('Move down')
            ->assertSee('Full width')
            ->assertDontSee('Image URL');
    }
}
