<?php

namespace App\Livewire\Admin\Blogs;

use App\Models\Blog;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Preview extends Component
{
    public int $blogId;

    public function mount(Blog $blog): void
    {
        Gate::authorize('view', $blog);

        $this->blogId = $blog->id;
    }

    public function render(): View
    {
        $blog = Blog::query()->findOrFail($this->blogId);
        Gate::authorize('view', $blog);

        return view('storefrontend.pages.blog-show', [
            'blog' => $blog,
            'isPreview' => true,
            'primaryImage' => $blog->primaryImage,
            'galleryImages' => $blog->featuredImages()->where('is_primary', false)->get(),
            'contentHtml' => $blog->renderedContent(forAdmin: true),
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Preview: '.$blog->title,
            'bodyClass' => 'page-body page-blog',
            'styles' => ['tokens', 'base', 'layout', 'components', 'pages', 'blog'],
            'pageScript' => 'blog',
            'robots' => 'noindex, nofollow',
        ]);
    }
}
