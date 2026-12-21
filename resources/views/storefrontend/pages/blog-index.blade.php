{{-- Server-rendered list of enabled, published blogs. Page JS only mounts the shared chrome. --}}
<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="blog-main">
        <div class="wrap page-pad">
            <nav class="crumbs" aria-label="Breadcrumb">
                <a href="{{ route('storefront.home') }}">Home</a>
                <span class="crumb-sep" aria-hidden="true"><x-storefront.icon name="chevron-right" class="icon-3" /></span>
                <span aria-current="page">Latest Blog</span>
            </nav>

            <h1 class="display-title">Latest Blog</h1>
            <p class="lede">Stories, tips and news from {{ brand()->name() }}.</p>

            @if ($blogs->isEmpty())
                <div class="blog-empty" data-testid="blog-empty">
                    <p>No blog posts yet. Please check back soon.</p>
                </div>
            @else
                <div class="blog-grid" data-testid="blog-grid">
                    @foreach ($blogs as $blog)
                        @php $href = route('storefront.blog.show', ['slug' => $blog->slug]); @endphp
                        <article class="blog-card" data-testid="blog-card-{{ $blog->slug }}">
                            <a class="blog-card__media" href="{{ $href }}" tabindex="-1" aria-hidden="true">
                                @if ($blog->primaryImage)
                                    <img
                                        src="{{ $blog->primaryImage->storefrontUrl() }}"
                                        alt=""
                                        loading="lazy"
                                        width="640"
                                        height="400"
                                    >
                                @else
                                    <span class="blog-card__placeholder">{{ mb_strtoupper(mb_substr($blog->title, 0, 1)) }}</span>
                                @endif
                            </a>
                            <div class="blog-card__body">
                                <p class="blog-card__date">{{ $blog->published_at->format('j F Y') }}</p>
                                <h2 class="blog-card__title"><a href="{{ $href }}">{{ $blog->title }}</a></h2>
                                <p class="blog-card__excerpt">{{ $blog->excerpt() }}</p>
                                <a class="blog-card__more" href="{{ $href }}">Read more</a>
                            </div>
                        </article>
                    @endforeach
                </div>

                @if ($blogs->hasPages())
                    <nav class="blog-pager" aria-label="Blog pages">
                        @if ($blogs->onFirstPage())
                            <span aria-disabled="true">Previous</span>
                        @else
                            <a href="{{ $blogs->previousPageUrl() }}" rel="prev">Previous</a>
                        @endif
                        <span>Page {{ $blogs->currentPage() }} of {{ $blogs->lastPage() }}</span>
                        @if ($blogs->hasMorePages())
                            <a href="{{ $blogs->nextPageUrl() }}" rel="next">Next</a>
                        @else
                            <span aria-disabled="true">Next</span>
                        @endif
                    </nav>
                @endif
            @endif
        </div>
    </main>

    @include('storefrontend.partials.footer')
</div>
