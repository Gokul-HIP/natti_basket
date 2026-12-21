<?php

namespace App\Livewire\Admin\Blogs;

use App\Enums\BlogImageKind;
use App\Models\Blog;
use App\Models\BlogImage;
use App\Services\BlogService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Form extends Component
{
    use WithFileUploads;

    public ?int $blogId = null;

    public string $title = '';

    public string $slug = '';

    public string $content = '';

    public string $published_at = '';

    public bool $is_enabled = false;

    /** Final ordered featured image IDs (saved ones and ones uploaded in this session). @var list<int> */
    public array $featuredIds = [];

    public ?int $primaryImageId = null;

    /** @var list<TemporaryUploadedFile> */
    public array $featuredUploads = [];

    public ?TemporaryUploadedFile $inlineUpload = null;

    /** Inline images uploaded during this editing session. @var list<int> */
    public array $sessionContentIds = [];

    public function mount(?Blog $blog = null): void
    {
        if ($blog !== null && $blog->exists) {
            Gate::authorize('update', $blog);

            $this->blogId = $blog->id;
            $this->title = $blog->title;
            $this->slug = $blog->slug;
            $this->content = $blog->content;
            $this->published_at = $blog->published_at?->format('Y-m-d\TH:i') ?? '';
            $this->is_enabled = $blog->is_enabled;

            $featured = $blog->featuredImages()->get();
            $this->featuredIds = $featured->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $this->primaryImageId = $featured->firstWhere('is_primary', true)?->id ?? ($this->featuredIds[0] ?? null);
        } else {
            Gate::authorize('create', Blog::class);
        }
    }

    public function updatedTitle(): void
    {
        if ($this->blogId === null && trim($this->slug) === '') {
            $this->slug = Str::slug($this->title);
        }
    }

    public function updatedFeaturedUploads(BlogService $service): void
    {
        $messages = [];

        foreach ($this->featuredUploads as $file) {
            if (count($this->featuredIds) >= BlogService::MAX_FEATURED_IMAGES) {
                $messages[] = 'A blog can have at most '.BlogService::MAX_FEATURED_IMAGES.' images.';
                break;
            }

            try {
                Validator::make(['image' => $file], [
                    'image' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
                ], [
                    'image.image' => 'Only JPEG, PNG or WebP images are allowed.',
                    'image.mimes' => 'Only JPEG, PNG or WebP images are allowed.',
                    'image.max' => 'Each image must be under 2 MB.',
                ])->validate();

                $image = $service->storePendingImage(auth()->user(), $file, BlogImageKind::Featured, 'image');
            } catch (ValidationException $e) {
                $messages[] = collect($e->errors())->flatten()->first();

                continue;
            }

            $this->featuredIds[] = $image->id;
            $this->primaryImageId ??= $image->id;
        }

        $this->featuredUploads = [];
        $this->resetErrorBag('featuredUploads');

        if ($messages !== []) {
            $this->addError('featuredUploads', implode(' ', array_unique($messages)));
        }
    }

    public function makePrimary(int $imageId): void
    {
        if (in_array($imageId, $this->featuredIds, true)) {
            $this->primaryImageId = $imageId;
        }
    }

    public function moveFeatured(int $imageId, string $direction): void
    {
        $index = array_search($imageId, $this->featuredIds, true);
        if ($index === false) {
            return;
        }

        $target = $direction === 'up' ? $index - 1 : $index + 1;
        if ($target < 0 || $target >= count($this->featuredIds)) {
            return;
        }

        [$this->featuredIds[$index], $this->featuredIds[$target]] = [$this->featuredIds[$target], $this->featuredIds[$index]];
    }

    /**
     * Saved images are removed when the blog is saved; images uploaded in this session are discarded now.
     */
    public function removeFeatured(int $imageId, BlogService $service): void
    {
        if (! in_array($imageId, $this->featuredIds, true)) {
            return;
        }

        $service->discardPendingImage(auth()->user(), $imageId);

        $this->featuredIds = array_values(array_filter($this->featuredIds, static fn (int $id): bool => $id !== $imageId));

        if ($this->primaryImageId === $imageId) {
            $this->primaryImageId = $this->featuredIds[0] ?? null;
        }
    }

    /**
     * Called by the editor after it has uploaded a file into $inlineUpload.
     *
     * @return array{id?: int, url?: string, error?: string}
     */
    public function storeInlineImage(BlogService $service): array
    {
        $file = $this->inlineUpload;
        $this->inlineUpload = null;

        try {
            Validator::make(['image' => $file], [
                'image' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
            ], [
                'image.required' => 'Choose an image to insert.',
                'image.image' => 'Only JPEG, PNG or WebP images are allowed.',
                'image.mimes' => 'Only JPEG, PNG or WebP images are allowed.',
                'image.max' => 'Each image must be under 2 MB.',
            ])->validate();

            $image = $service->storePendingImage(auth()->user(), $file, BlogImageKind::Content, 'image');
        } catch (ValidationException $e) {
            return ['error' => (string) collect($e->errors())->flatten()->first()];
        }

        $this->sessionContentIds[] = $image->id;

        return ['id' => $image->id, 'url' => $image->adminUrl()];
    }

    public function save(BlogService $service): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:180'],
            'slug' => ['nullable', 'string', 'max:190'],
        ]);

        try {
            $payload = [
                'title' => $this->title,
                'slug' => $this->slug,
                'content' => $this->content,
                'published_at' => $this->published_at,
                'is_enabled' => $this->is_enabled,
                'featured_ids' => $this->featuredIds,
                'primary_image_id' => $this->primaryImageId,
                'session_content_ids' => $this->sessionContentIds,
            ];

            if ($this->blogId !== null) {
                $blog = Blog::query()->findOrFail($this->blogId);
                $saved = $service->update(auth()->user(), $blog, $payload);
            } else {
                $saved = $service->create(auth()->user(), $payload);
            }
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Save Failed', message: collect($e->errors())->flatten()->first() ?? 'Please fix validation errors.');

            throw $e;
        }

        session()->flash('naati_toast', [
            'type' => 'success',
            'title' => $this->blogId ? 'Blog Updated' : 'Blog Created',
            'message' => $saved->title.' saved.',
        ]);

        $this->redirectRoute('admin.blogs.index', navigate: true);
    }

    public function render(): View
    {
        $byId = BlogImage::query()
            ->whereIn('id', $this->featuredIds)
            ->get()
            ->keyBy('id');

        $featuredImages = collect($this->featuredIds)
            ->map(static fn (int $id): ?BlogImage => $byId->get($id))
            ->filter()
            ->values();

        $contentImageUrls = $this->blogId !== null
            ? (Blog::query()->find($this->blogId)?->contentImageAdminUrls() ?? [])
            : [];

        return view('livewire.admin.blogs.form', [
            'featuredImages' => $featuredImages,
            'contentImageUrls' => $contentImageUrls,
        ])->layout('layouts.admin', [
            'title' => $this->blogId ? 'Edit Blog' : 'Add Blog',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Content'],
                ['label' => 'Blog', 'url' => route('admin.blogs.index')],
                ['label' => $this->blogId ? 'Edit' : 'Add Blog'],
            ],
        ]);
    }
}
