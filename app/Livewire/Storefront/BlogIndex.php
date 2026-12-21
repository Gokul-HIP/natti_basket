<?php

namespace App\Livewire\Storefront;

use App\Models\Blog;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class BlogIndex extends Component
{
    public function mount(): void
    {
        abort_unless(Blog::featureEnabled(), 404);
    }

    public function render(): View
    {
        abort_unless(Blog::featureEnabled(), 404);

        $blogs = Blog::query()
            ->visibleToShoppers()
            ->with('primaryImage')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(9)
            ->withQueryString();

        return view('storefrontend.pages.blog-index', [
            'blogs' => $blogs,
        ])->layout('storefrontend.layouts.app', [
            'title' => 'Latest Blog — '.brand()->name(),
            'description' => 'Stories, tips and news from '.brand()->name().'.',
            'bodyClass' => 'page-body page-blog',
            'styles' => ['tokens', 'base', 'layout', 'components', 'pages', 'blog'],
            'pageScript' => 'blog',
        ]);
    }
}
