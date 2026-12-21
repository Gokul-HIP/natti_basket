<?php

namespace App\Livewire\Admin\Blogs;

use App\Models\Blog;
use App\Services\BlogService;
use App\Services\SystemSettingService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Blog::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function toggle(int $blogId, BlogService $service): void
    {
        $blog = Blog::query()->findOrFail($blogId);
        $updated = $service->setEnabled(auth()->user(), $blog, ! $blog->is_enabled);

        $this->dispatch(
            'naati-toast',
            type: $updated->is_enabled ? 'success' : 'info',
            title: $updated->is_enabled ? 'Blog Enabled' : 'Blog Disabled',
            message: $updated->title,
        );
    }

    public function toggleFeature(SystemSettingService $settings): void
    {
        $enable = ! $settings->isBlogFeatureEnabled();
        $settings->updateBlogFeatureEnabled(auth()->user(), $enable);

        $this->dispatch(
            'naati-toast',
            type: $enable ? 'success' : 'info',
            title: $enable ? 'Blog Feature Enabled' : 'Blog Feature Disabled',
            message: $enable ? 'The Blog is visible to shoppers again.' : 'The Blog is hidden from shoppers. Blog posts keep their own status.',
        );
    }

    public function delete(int $blogId, BlogService $service): void
    {
        $blog = Blog::query()->findOrFail($blogId);
        $title = $blog->title;
        $service->delete(auth()->user(), $blog);

        $this->dispatch('naati-toast', type: 'warning', title: 'Blog Deleted', message: $title);
    }

    public function render(): View
    {
        $query = Blog::query()->with('primaryImage')->orderByDesc('published_at')->orderByDesc('id');

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(static function ($q) use ($like): void {
                $q->where('title', 'like', $like)->orWhere('slug', 'like', $like);
            });
        }

        return view('livewire.admin.blogs.index', [
            'blogs' => $query->paginate(15),
            'featureEnabled' => Blog::featureEnabled(),
        ])->layout('layouts.admin', [
            'title' => 'Blog',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Content'],
                ['label' => 'Blog'],
            ],
        ]);
    }
}
