<?php

namespace App\Services;

use App\Enums\BlogImageKind;
use App\Models\Blog;
use App\Models\BlogImage;
use App\Models\User;
use App\Support\BlogContentImages;
use App\Support\BlogHtmlSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BlogService
{
    public const MAX_FEATURED_IMAGES = 12;

    /** Uploaded-but-never-saved images older than this are purged. */
    public const PENDING_IMAGE_TTL_HOURS = 24;

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly BlogHtmlSanitizer $sanitizer,
        private readonly BlogContentImages $contentImages,
        private readonly CatalogueMediaService $media,
    ) {}

    /**
     * @param  array<string, mixed>  $data  title, slug, content, published_at, is_enabled and optionally
     *                                      featured_ids (final ordered featured image IDs), primary_image_id,
     *                                      session_content_ids (inline image IDs uploaded in this editing session)
     *
     * @throws ValidationException
     */
    public function create(User $actor, array $data): Blog
    {
        Gate::forUser($actor)->authorize('create', Blog::class);

        $blog = $this->persist($actor, null, $data);

        $this->auditLogger->log(
            action: 'blog.created',
            subject: $blog,
            targetLabel: $blog->title,
            newState: $this->snapshot($blog),
        );

        return $blog;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(User $actor, Blog $blog, array $data): Blog
    {
        Gate::forUser($actor)->authorize('update', $blog);

        $previous = $this->snapshot($blog);

        $blog = $this->persist($actor, $blog, $data);

        $this->auditLogger->log(
            action: 'blog.updated',
            subject: $blog,
            targetLabel: $blog->title,
            previousState: $previous,
            newState: $this->snapshot($blog),
        );

        return $blog;
    }

    public function setEnabled(User $actor, Blog $blog, bool $enabled): Blog
    {
        Gate::forUser($actor)->authorize('update', $blog);

        $previous = $this->snapshot($blog);

        $blog->is_enabled = $enabled;
        if ($enabled && $blog->published_at === null) {
            $blog->published_at = now();
        }
        $blog->updated_by = $actor->id;
        $blog->save();

        $this->auditLogger->log(
            action: $enabled ? 'blog.enabled' : 'blog.disabled',
            subject: $blog,
            targetLabel: $blog->title,
            previousState: $previous,
            newState: $this->snapshot($blog),
        );

        return $blog;
    }

    public function delete(User $actor, Blog $blog): void
    {
        Gate::forUser($actor)->authorize('delete', $blog);

        $previous = $this->snapshot($blog);
        $title = $blog->title;
        $paths = $blog->images()->pluck('path')->all();

        $blog->delete();

        $this->deleteFilesIfUnreferenced($paths);

        $this->auditLogger->log(
            action: 'blog.deleted',
            subject: $blog,
            targetLabel: $title,
            previousState: $previous,
        );
    }

    /**
     * Validate and store an uploaded image as a not-yet-attached row owned by the actor.
     * It is attached to a blog when that blog is saved.
     *
     * @throws ValidationException
     */
    public function storePendingImage(User $actor, UploadedFile $file, BlogImageKind $kind, string $errorKey = 'image'): BlogImage
    {
        abort_unless($actor->can('blogs.create') || $actor->can('blogs.update'), 403);

        $this->purgeStalePendingImages();

        $stored = $this->media->storeImage($file, CatalogueMediaService::DIRECTORY_BLOGS, $errorKey);

        return BlogImage::query()->create([
            'blog_id' => null,
            'uploaded_by' => $actor->id,
            'kind' => $kind,
            'disk' => CatalogueMediaService::DISK,
            'path' => $stored['path'],
            'original_name' => $stored['original_name'],
        ]);
    }

    /**
     * Delete a pending (unsaved) image the actor uploaded. Saved images are never touched here.
     */
    public function discardPendingImage(User $actor, int $imageId): bool
    {
        $image = BlogImage::query()
            ->whereNull('blog_id')
            ->where('uploaded_by', $actor->id)
            ->find($imageId);

        if ($image === null) {
            return false;
        }

        $path = $image->path;
        $image->delete();
        $this->deleteFilesIfUnreferenced([$path]);

        return true;
    }

    public function purgeStalePendingImages(): void
    {
        $stale = BlogImage::query()
            ->whereNull('blog_id')
            ->where('created_at', '<', now()->subHours(self::PENDING_IMAGE_TTL_HOURS))
            ->get();

        $paths = $stale->pluck('path')->all();
        BlogImage::query()->whereIn('id', $stale->pluck('id'))->delete();
        $this->deleteFilesIfUnreferenced($paths);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function persist(User $actor, ?Blog $existing, array $data): Blog
    {
        $validated = $this->validate($data, $existing);

        $featuredIds = null;
        if (array_key_exists('featured_ids', $data)) {
            $featuredIds = array_values(array_unique(array_map('intval', (array) $data['featured_ids'])));
            if (count($featuredIds) > self::MAX_FEATURED_IMAGES) {
                throw ValidationException::withMessages([
                    'featured_ids' => 'A blog can have at most '.self::MAX_FEATURED_IMAGES.' images.',
                ]);
            }
        }
        $primaryId = isset($data['primary_image_id']) ? (int) $data['primary_image_id'] : null;
        $sessionContentIds = array_map('intval', (array) ($data['session_content_ids'] ?? []));

        $removedPaths = [];

        $blog = DB::transaction(function () use ($actor, $existing, $validated, $featuredIds, $primaryId, $sessionContentIds, &$removedPaths): Blog {
            $attributes = [
                'title' => $validated['title'],
                'slug' => $validated['slug'],
                'content' => $validated['content'],
                'is_enabled' => $validated['is_enabled'],
                'published_at' => $validated['published_at'],
                'updated_by' => $actor->id,
            ];

            if ($existing !== null) {
                $blog = Blog::query()->lockForUpdate()->findOrFail($existing->id);
                $blog->update($attributes);
            } else {
                $blog = Blog::query()->create($attributes + ['created_by' => $actor->id]);
            }

            $this->syncContentImages($actor, $blog, $sessionContentIds, $removedPaths);

            if ($featuredIds !== null) {
                $this->syncFeaturedImages($actor, $blog, $featuredIds, $primaryId, $removedPaths);
            }

            return $blog;
        });

        $this->deleteFilesIfUnreferenced($removedPaths);

        return $blog->refresh();
    }

    /**
     * Attach inline images referenced by the HTML, drop references to images this blog cannot use,
     * and delete this blog's content images that the HTML no longer references.
     *
     * @param  list<int>  $sessionContentIds
     * @param  list<string>  $removedPaths
     */
    private function syncContentImages(User $actor, Blog $blog, array $sessionContentIds, array &$removedPaths): void
    {
        $referenced = $this->contentImages->extractIds((string) $blog->content);

        $own = $blog->contentImages()->lockForUpdate()->get()->keyBy('id');
        $pending = BlogImage::query()
            ->whereNull('blog_id')
            ->where('uploaded_by', $actor->id)
            ->where('kind', BlogImageKind::Content->value)
            ->whereIn('id', array_values(array_unique([...$referenced, ...$sessionContentIds])))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $usableIds = array_values(array_intersect($referenced, [...$own->keys()->all(), ...$pending->keys()->all()]));

        if (count($usableIds) !== count($referenced)) {
            $blog->content = $this->contentImages->keepOnly((string) $blog->content, $usableIds);
            $blog->save();
        }

        foreach ($usableIds as $id) {
            if ($pending->has($id)) {
                $pending[$id]->update(['blog_id' => $blog->id]);
            }
        }

        foreach ($own as $id => $image) {
            if (! in_array($id, $usableIds, true)) {
                $removedPaths[] = $image->path;
                $image->delete();
            }
        }

        foreach ($pending as $id => $image) {
            if (in_array($id, $sessionContentIds, true) && ! in_array($id, $usableIds, true)) {
                $removedPaths[] = $image->path;
                $image->delete();
            }
        }
    }

    /**
     * @param  list<int>  $featuredIds
     * @param  list<string>  $removedPaths
     *
     * @throws ValidationException
     */
    private function syncFeaturedImages(User $actor, Blog $blog, array $featuredIds, ?int $primaryId, array &$removedPaths): void
    {
        $own = $blog->featuredImages()->lockForUpdate()->get()->keyBy('id');
        $pending = BlogImage::query()
            ->whereNull('blog_id')
            ->where('uploaded_by', $actor->id)
            ->where('kind', BlogImageKind::Featured->value)
            ->whereIn('id', $featuredIds)
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($featuredIds as $id) {
            if (! $own->has($id) && ! $pending->has($id)) {
                throw ValidationException::withMessages([
                    'featured_ids' => 'One of the selected images is not available for this blog.',
                ]);
            }
        }

        foreach ($own as $id => $image) {
            if (! in_array($id, $featuredIds, true)) {
                $removedPaths[] = $image->path;
                $image->delete();
            }
        }

        $primary = $primaryId !== null && in_array($primaryId, $featuredIds, true)
            ? $primaryId
            : ($featuredIds[0] ?? null);

        foreach ($featuredIds as $index => $id) {
            $image = $own->get($id) ?? $pending->get($id);
            $image->update([
                'blog_id' => $blog->id,
                'sort_order' => $index,
                'is_primary' => $id === $primary,
            ]);
        }
    }

    /**
     * Delete stored files that no blog_images row references any more.
     *
     * @param  list<string>  $paths
     */
    private function deleteFilesIfUnreferenced(array $paths): void
    {
        foreach (array_unique($paths) as $path) {
            if (! BlogImage::query()->where('path', $path)->exists()) {
                $this->media->deleteIfUnreferenced($path);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, slug: string, content: string, is_enabled: bool, published_at: Carbon|null}
     *
     * @throws ValidationException
     */
    private function validate(array $data, ?Blog $existing): array
    {
        $slugInput = Str::lower(trim((string) ($data['slug'] ?? '')));
        $title = trim((string) ($data['title'] ?? ''));
        if ($slugInput === '') {
            $slugInput = Str::slug($title);
        }

        $cleanContent = $this->sanitizer->sanitize((string) ($data['content'] ?? ''));

        $validator = Validator::make([
            'title' => $title,
            'slug' => $slugInput,
            'content' => $cleanContent,
            'published_at' => $data['published_at'] ?? null,
        ], [
            'title' => ['required', 'string', 'max:180'],
            'slug' => [
                'required',
                'string',
                'max:190',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('blogs', 'slug')->ignore($existing?->id),
            ],
            'content' => ['required', 'string', 'max:200000'],
            'published_at' => ['nullable', 'date'],
        ], [
            'slug.regex' => 'The slug may only contain lowercase letters, numbers, and single hyphens.',
            'slug.unique' => 'This slug is already used by another blog.',
            'content.required' => 'Blog content cannot be empty.',
        ]);

        $validated = $validator->validate();

        $textOnly = trim(strip_tags($cleanContent));
        if ($textOnly === '' && ! str_contains($cleanContent, '<img')) {
            throw ValidationException::withMessages(['content' => 'Blog content cannot be empty.']);
        }

        $isEnabled = filter_var($data['is_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $publishedAt = filled($validated['published_at'] ?? null)
            ? Carbon::parse((string) $validated['published_at'], config('app.timezone'))
            : null;

        if ($isEnabled && $publishedAt === null) {
            $publishedAt = now();
        }

        return [
            'title' => $validated['title'],
            'slug' => $validated['slug'],
            'content' => $cleanContent,
            'is_enabled' => $isEnabled,
            'published_at' => $publishedAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Blog $blog): array
    {
        return [
            'title' => $blog->title,
            'slug' => $blog->slug,
            'is_enabled' => $blog->is_enabled,
            'published_at' => $blog->published_at?->toIso8601String(),
            'featured_image_count' => $blog->exists ? $blog->featuredImages()->count() : 0,
            'content_image_count' => $blog->exists ? $blog->contentImages()->count() : 0,
        ];
    }
}
