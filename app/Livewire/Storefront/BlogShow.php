<?php

namespace App\Livewire\Storefront;

use App\Models\Blog;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class BlogShow extends Component
{
    public string $slug = '';

    /**
     * Only the slug (already public in the URL) is held as component state;
     * the blog is re-queried through the shopper-visible scope on every render
     * so a disabled or unpublished blog can never be serialised to the page.
     */
    public function mount(string $slug): void
    {
        $this->slug = $slug;

        $this->visibleBlog();
    }

    public function render(): View
    {
        $blog = $this->visibleBlog();

        return view('storefrontend.pages.blog-show', [
            'blog' => $blog,
            'primaryImage' => $blog->primaryImage,
            'galleryImages' => $blog->featuredImages()->where('is_primary', false)->get(),
            'contentHtml' => $blog->renderedContent(),
        ])->layout('storefrontend.layouts.app', [
            'title' => $blog->title.' — '.brand()->name(),
            'description' => $blog->excerpt(155),
            'bodyClass' => 'page-body page-blog',
            'styles' => ['tokens', 'base', 'layout', 'components', 'pages', 'blog'],
            'pageScript' => 'blog',
        ]);
    }

    private function visibleBlog(): Blog
    {
        return Blog::query()
            ->visibleToShoppers()
            ->where('slug', $this->slug)
            ->firstOrFail();
    }
}
