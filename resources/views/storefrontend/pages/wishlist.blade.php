{{-- Livewire owns wishlist list state; page JS only mounts chrome / cart helpers. --}}
<div>
    @include('storefrontend.partials.header')
    @include('storefrontend.partials.catalogue-bootstrap')

    <main id="main" data-testid="wishlist-main">
        <div class="wrap page-pad">
            <nav class="crumbs" aria-label="Breadcrumb" data-testid="wishlist-breadcrumb">
                <a href="{{ route('storefront.home') }}">Home</a>
                <span class="crumb-sep" aria-hidden="true"><x-storefront.icon name="chevron-right" class="icon-3" /></span>
                <a href="{{ route('storefront.profile') }}">My Account</a>
                <span class="crumb-sep" aria-hidden="true"><x-storefront.icon name="chevron-right" class="icon-3" /></span>
                <span aria-current="page">Wishlist</span>
            </nav>

            <div class="page-head">
                <div>
                    <div class="title-row">
                        <h1 class="display-title">My Wishlist</h1>
                        <span class="count-chip" data-testid="wishlist-saved-count">
                            <x-storefront.icon name="heart" class="icon-sm icon-fill count-chip__heart" />
                            {{ $wishlistCount }} Saved {{ $wishlistCount === 1 ? 'Item' : 'Items' }}
                        </span>
                    </div>
                    <p class="lede">Your favourite farm-fresh picks, all in one place.</p>
                </div>
            </div>

            @if ($wishlistCount === 0)
                <div class="empty empty--wishlist" data-testid="wishlist-empty">
                    <span class="empty-icon"><x-storefront.icon name="heart" class="icon-5" /></span>
                    <h2>Your wishlist is waiting!</h2>
                    <p>Save your favourite farm-fresh products here and find them whenever you need them.</p>
                    <a class="btn btn-primary" href="{{ route('storefront.home') }}#products">Explore Products</a>
                </div>
            @else
                <div class="tool-row">
                    <div role="group" aria-label="Availability filter" class="filter-pills">
                        @foreach ([
                            'all' => 'All Products',
                            'in_stock' => 'In Stock',
                            'out_of_stock' => 'Out of Stock',
                        ] as $id => $label)
                            <button
                                type="button"
                                wire:click="$set('filter', '{{ $id }}')"
                                aria-pressed="{{ $filter === $id ? 'true' : 'false' }}"
                            >{{ $label }}</button>
                        @endforeach
                    </div>
                    <label class="sort-label">
                        <span>Sort by:</span>
                        <select aria-label="Sort wishlist" wire:model.live="sort">
                            <option value="recent">Recently Added</option>
                            <option value="price_asc">Price – Low to High</option>
                            <option value="price_desc">Price – High to Low</option>
                            <option value="name">Name</option>
                        </select>
                    </label>
                </div>

                @if ($wishlistItems === [])
                    <p class="muted center filter-empty">No saved products match this filter.</p>
                @else
                    <div class="product-grid" id="product-grid" data-testid="wishlist-product-grid">
                        @foreach ($wishlistItems as $item)
                            @php
                                $slug = (string) ($item['slug'] ?? $item['id'] ?? '');
                                $name = (string) ($item['name'] ?? '');
                                $href = route('storefront.product', ['id' => $slug]);
                                $unitSuffix = (string) ($item['unit'] ?? 'kg');
                                $inStock = (bool) ($item['inStock'] ?? true);
                                $cartQty = (int) (($cartQtyMap ?? [])[$name] ?? 0);
                                $sizesLabel = $item['availableSizesLabel']
                                    ?? (isset($item['availableSizes']) && is_array($item['availableSizes']) && $item['availableSizes'] !== []
                                        ? 'Available: '.implode(', ', $item['availableSizes'])
                                        : null);
                            @endphp
                            <article
                                class="product-card"
                                data-testid="wishlist-product-{{ $slug }}"
                                wire:key="wishlist-{{ $slug }}"
                            >
                                <div class="product-card__media">
                                    <a href="{{ $href }}">
                                        <img
                                            src="{{ $item['img'] }}"
                                            alt="{{ $name }}"
                                            loading="lazy"
                                            width="640"
                                            height="480"
                                        >
                                    </a>
                                    <span class="product-card__tag">{{ $item['tag'] ?? 'Farm Fresh' }}</span>
                                    <button
                                        type="button"
                                        class="product-card__wish is-saved"
                                        aria-label="Remove from wishlist"
                                        aria-pressed="true"
                                        wire:click="remove('{{ $slug }}')"
                                        wire:loading.attr="disabled"
                                        data-testid="wishlist-remove-{{ $slug }}"
                                    >
                                        <x-storefront.icon
                                            name="heart"
                                            class="icon-4 icon-fill"
                                            data-testid="wishlist-heart-{{ $slug }}"
                                        />
                                    </button>
                                </div>
                                <p class="product-card__stock-line">
                                    <span class="product-card__dot{{ $inStock ? '' : ' is-out' }}"></span> {{ $inStock ? 'In Stock' : 'Out of Stock' }}
                                </p>
                                <h3><a href="{{ $href }}">{{ $name }}</a></h3>
                                <p class="product-card__meta">{{ $item['meta'] ?? '' }}</p>
                                @if (filled($sizesLabel))
                                    <p class="product-card__sizes">{{ $sizesLabel }}</p>
                                @endif
                                <div class="product-card__row">
                                    <div>
                                        <b>₹{{ $item['price'] }}</b>
                                        <span class="product-card__unit">/{{ $unitSuffix }}</span>
                                        @if (! empty($item['mrp']))
                                            <p class="product-card__mrp">₹{{ $item['mrp'] }}</p>
                                        @endif
                                    </div>
                                    <div class="product-card__action" data-cart-action="{{ $name }}" data-in-stock="{{ $inStock ? '1' : '0' }}">
                                        @if (! $inStock)
                                            <button type="button" disabled class="product-card__stock">Out of Stock</button>
                                        @elseif ($cartQty > 0)
                                            <div class="product-card__stepper">
                                                <button type="button" aria-label="Remove one" data-add="{{ $name }}" data-delta="-1">
                                                    <x-storefront.icon name="minus" class="icon-3" />
                                                </button>
                                                <span aria-live="polite">{{ $cartQty }}</span>
                                                <button type="button" aria-label="Add one" data-add="{{ $name }}" data-delta="1">
                                                    <x-storefront.icon name="plus" class="icon-3" />
                                                </button>
                                            </div>
                                        @else
                                            <button
                                                type="button"
                                                class="product-card__add"
                                                data-add="{{ $name }}"
                                                data-delta="1"
                                            >Add</button>
                                        @endif
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            @endif
        </div>
    </main>

    @include('storefrontend.partials.footer')
</div>
