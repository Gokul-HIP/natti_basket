<div>
    <main id="main" class="home-main">
        <div class="wrap">
            <div id="catalog" aria-live="polite">
                @if ($basketCards !== [])
                    <section class="category" aria-labelledby="weekly-baskets-title" data-category="Weekly Baskets" wire:key="webview-weekly-baskets" data-testid="weekly-baskets">
                        <h2 class="category__title" id="weekly-baskets-title">
                            Weekly Baskets
                            <span>{{ count($basketCards) }}</span>
                        </h2>
                        <div class="product-grid">
                            @foreach ($basketCards as $basket)
                                @include('webview.partials.basket-card', ['basket' => $basket])
                            @endforeach
                        </div>
                    </section>
                @endif

                @if ($sections === [] && $basketCards === [])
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
