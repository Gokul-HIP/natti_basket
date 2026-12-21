<div>
    <main id="main" class="home-main">
        <div class="wrap">
            <div id="catalog" aria-live="polite">
                @if ($sections === [])
                    <p class="catalog-empty" role="status">
                        @if ($search !== '')
                            No products match “{{ $search }}”. Try a different name.
                        @else
                            No produce is available right now. Please check back shortly.
                        @endif
                    </p>
                @else
                    @foreach ($sections as $section)
                        @php
                            $catId = 'cat-'.\Illuminate\Support\Str::slug($section['slug'] ?: $section['name']);
                        @endphp
                        <section
                            class="category"
                            aria-labelledby="{{ $catId }}"
                            data-category="{{ $section['name'] }}"
                            wire:key="webview-cat-{{ $catId }}"
                        >
                            <h2 class="category__title" id="{{ $catId }}">
                                {{ $section['name'] }}
                                <span>{{ count($section['items']) }}</span>
                            </h2>
                            <div class="product-grid">
                                @foreach ($section['items'] as $product)
                                    @include('webview.partials.product-card', ['product' => $product])
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                @endif
            </div>
        </div>
    </main>

    @include('webview.partials.bottom-bar', ['totals' => $totals])
</div>
