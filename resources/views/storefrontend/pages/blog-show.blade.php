{{-- Content is sanitised on save and re-sanitised on render; image IDs are swapped for secure image-route URLs. --}}
@php
    $isPreview = $isPreview ?? false;
    $imageUrl = static fn ($image): string => $isPreview ? $image->adminUrl() : $image->storefrontUrl();
@endphp
<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="blog-article-main">
        <div class="wrap page-pad">
            <nav class="crumbs" aria-label="Breadcrumb">
                <a href="{{ route('storefront.home') }}">Home</a>
                <span class="crumb-sep" aria-hidden="true"><x-storefront.icon name="chevron-right" class="icon-3" /></span>
                <a href="{{ route('storefront.blog.index') }}">Latest Blog</a>
                <span class="crumb-sep" aria-hidden="true"><x-storefront.icon name="chevron-right" class="icon-3" /></span>
                <span aria-current="page">{{ $blog->title }}</span>
            </nav>

            <article class="blog-article" data-testid="blog-article">
                @if ($isPreview)
                    <p class="blog-preview-banner" data-testid="blog-preview-banner">
                        Admin preview.
                        @if ($blog->isVisibleToShoppers())
                            This blog is live for shoppers.
                        @elseif (! \App\Models\Blog::featureEnabled())
                            This blog is not visible to shoppers (the Blog feature is switched off).
                        @else
                            This blog is not visible to shoppers
                            ({{ $blog->is_enabled ? 'scheduled for a future date' : 'disabled' }}).
                        @endif
                    </p>
                @endif

                <h1 class="blog-article__title">{{ $blog->title }}</h1>
                @if ($blog->published_at)
                    <p class="blog-article__date">{{ $blog->published_at->format('j F Y') }}</p>
                @endif

                @if ($primaryImage)
                    <img class="blog-article__image" src="{{ $imageUrl($primaryImage) }}" alt="{{ $blog->title }}" width="1200" height="630" data-testid="blog-hero">
                @endif

                <div class="blog-prose" data-testid="blog-content">{!! $contentHtml !!}</div>

                @if ($galleryImages->isNotEmpty())
                    <div class="blog-gallery" data-testid="blog-gallery">
                        @foreach ($galleryImages as $image)
                            <img src="{{ $imageUrl($image) }}" alt="{{ $blog->title }}" loading="lazy" width="600" height="400">
                        @endforeach
                    </div>
                @endif

                @unless ($isPreview)
                    <a class="blog-back" href="{{ route('storefront.blog.index') }}">&larr; Back to Latest Blog</a>
                @endunless
            </article>
        </div>
    </main>

    @include('storefrontend.partials.footer')
</div>
