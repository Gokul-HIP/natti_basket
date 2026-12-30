{{-- Catalogue data is Livewire/Eloquent; home.js paints cards and owns cart/wishlist demo hooks. --}}
@php
  $hasWeeklyBaskets = ($weeklyBaskets ?? []) !== [];
@endphp
<div>
  @include('storefrontend.partials.header')
  @include('storefrontend.partials.catalogue-bootstrap')

  <section id="home" class="hero scroll-target">
    <div class="wrap hero__grid">
      <div>
        <span class="hero__kicker">Harvested at dawn • Bengaluru</span>
        <h1>Fresh. Naati. Straight to Your Home.</h1>
        <p class="hero__lead">Fresh vegetables sourced from local farmers and delivered to your doorstep.</p>
        <div class="hero__actions">
          <a class="btn-hero" href="#products">Shop Now <span data-icon="arrow-right" data-icon-class="icon-4"></span></a>
          @if ($hasWeeklyBaskets)
            <a class="btn-hero-ghost" href="#baskets"><span data-icon="shopping-basket" data-icon-class="icon-4"></span> Explore Weekly Baskets</a>
          @endif
        </div>
      </div>
      <div class="hero__frame">
        <img src="{{ asset('storefront/assets/images/hero-basket.jpg') }}" alt="Basket of fresh vegetables" width="1024" height="1024">
        <div class="hero__caption">
          <div>
            <p class="eyebrow">Today's farm dispatch</p>
            <p>100% Traceable Harvest</p>
          </div>
          <span class="hero__rating"><span data-icon="star" data-icon-class="icon-3 icon-fill star"></span> 4.9</span>
        </div>
      </div>
    </div>
  </section>

  <main id="main">
    <div class="wrap">
      <section class="section-loose" aria-labelledby="category-heading">
        <div class="section-head">
          <div>
            <p class="eyebrow">01 / Browse by harvest</p>
            <h2 id="category-heading" class="section-title">Shop by Category</h2>
          </div>
          <p class="section-lede">Explore our daily selection of native Indian varieties, crisp leafy greens, and curated family baskets.</p>
        </div>
        <div class="cat-carousel" data-cat-carousel>
          <button
            type="button"
            class="cat-carousel__btn cat-carousel__btn--prev"
            data-cat-prev
            aria-label="Scroll categories left"
            hidden
          >
            <span data-icon="chevron-right" data-icon-class="icon-5"></span>
          </button>
          <div
            class="cat-row"
            data-testid="catalogue-categories"
            data-cat-row
            data-open-id="{{ $initialOpenCategoryId ?? '' }}"
            data-category="{{ $category }}"
            tabindex="0"
          >
            @forelse ($catalogueCategories as $mainCategory)
            @php
              $children = $mainCategory['children'] ?? [];
              $expandable = ! empty($mainCategory['expandable']);
              $mainId = (int) $mainCategory['id'];
              $mainSlug = $mainCategory['slug'] ?? '';
              $childSlugs = collect($children)->pluck('slug')->all();
              $isMainActive = $category === $mainSlug;
              $hasChildSelection = in_array($category, $childSlugs, true);
              $isGroupOpen = (string) ($initialOpenCategoryId ?? '') === (string) $mainId;
            @endphp
            <div
              class="cat{{ $isGroupOpen ? ' is-open' : '' }}"
              data-cat-group
              data-cat-id="{{ $mainId }}"
              data-expandable="{{ $expandable ? '1' : '0' }}"
              style="--subs: {{ count($children) }}"
            >
              @if ($expandable)
                <a
                  href="/?category={{ urlencode($mainSlug) }}#products"
                  class="category-card{{ $isMainActive ? ' is-active' : '' }}{{ $hasChildSelection ? ' has-selection' : '' }}"
                  data-cat-link="{{ $mainSlug }}"
                  data-cat-name="{{ $mainCategory['name'] }}"
                  data-testid="category-card-{{ $mainSlug }}"
                  @if ($isMainActive) aria-current="true" @endif
                >
                  <span class="cat-card__media">
                    <img src="{{ $mainCategory['img'] }}" alt="" loading="lazy" decoding="async" width="512" height="512">
                  </span>
                  <span class="cat-card__text">
                    <h3>{{ $mainCategory['name'] }}</h3>
                    @if (count($children) > 0)
                      <p>{{ $mainCategory['countLabel'] }}</p>
                    @endif
                  </span>
                </a>
                <div class="subs-wrap" data-cat-subs-wrap>
                  <div
                    id="cat-subs-{{ $mainId }}"
                    class="subs"
                    role="group"
                    aria-label="{{ $mainCategory['name'] }} sub-categories"
                    data-cat-subs
                    @if (! $isGroupOpen) aria-hidden="true" inert @endif
                  >
                    <div class="subs__inner">
                      @foreach ($children as $index => $child)
                        @php $isChildActive = $category === ($child['slug'] ?? ''); @endphp
                        <a
                          href="/?category={{ urlencode($child['slug']) }}#products"
                          class="category-card{{ $isChildActive ? ' is-active' : '' }}"
                          style="--i: {{ $index }}"
                          data-cat-link="{{ $child['slug'] }}"
                          data-cat-name="{{ $child['name'] }}"
                          data-testid="category-card-{{ $child['slug'] }}"
                          @if ($isChildActive) aria-current="true" @endif
                        >
                          <span class="cat-card__media">
                            <img src="{{ $child['img'] }}" alt="" loading="lazy" decoding="async" width="512" height="512">
                          </span>
                          <span class="cat-card__text">
                            <h3>{{ $child['name'] }}</h3>
                            <p>{{ $child['countLabel'] }}</p>
                          </span>
                        </a>
                      @endforeach
                    </div>
                  </div>
                </div>
              @else
                <a
                  href="/?category={{ urlencode($mainSlug) }}#products"
                  class="category-card{{ $isMainActive ? ' is-active' : '' }}"
                  data-cat-link="{{ $mainSlug }}"
                  data-cat-name="{{ $mainCategory['name'] }}"
                  data-testid="category-card-{{ $mainSlug }}"
                  @if ($isMainActive) aria-current="true" @endif
                >
                  <span class="cat-card__media">
                    <img src="{{ $mainCategory['img'] }}" alt="" loading="lazy" decoding="async" width="512" height="512">
                  </span>
                  <span class="cat-card__text">
                    <h3>{{ $mainCategory['name'] }}</h3>
                  </span>
                </a>
              @endif
            </div>
          @empty
            <p class="muted" data-testid="catalogue-categories-empty">Categories will appear here once the catalogue is published.</p>
          @endforelse
          </div>
          <button
            type="button"
            class="cat-carousel__btn cat-carousel__btn--next"
            data-cat-next
            aria-label="Scroll categories right"
            hidden
          >
            <span data-icon="chevron-right" data-icon-class="icon-5"></span>
          </button>
        </div>
      </section>

      <section id="products" class="section-block scroll-target" aria-labelledby="product-heading">
        @php
          $hasMobileFilters = ($filter !== 'all') || ($category !== '');
          $chipLabels = ['naati' => 'Naati Specials', 'under50' => 'Under ₹50', 'offers' => 'Offers', 'leafy' => 'Leafy Greens'];
          $sortLabels = [
            'featured' => 'Featured',
            'name_asc' => 'Name A–Z',
            'name_desc' => 'Name Z–A',
            'price_asc' => 'Price low–high',
            'price_desc' => 'Price high–low',
            'discount_desc' => 'Biggest discount',
          ];
          $activeCatLabel = '';
          if ($category !== '') {
              foreach ($catalogueCategories as $mc) {
                  if (($mc['slug'] ?? '') === $category) {
                      $activeCatLabel = (string) ($mc['name'] ?? $category);
                      break;
                  }
                  foreach ($mc['children'] ?? [] as $cc) {
                      if (($cc['slug'] ?? '') === $category) {
                          $activeCatLabel = (string) ($cc['name'] ?? $category);
                          break 2;
                      }
                  }
              }
              if ($activeCatLabel === '') {
                  $activeCatLabel = $category;
              }
          }
          $productHeadingLabel = match (true) {
              $category !== '' && $activeCatLabel !== '' => $activeCatLabel,
              $filter === 'leafy' => 'Leafy Greens',
              $filter === 'offers' => 'Offers',
              default => 'Popular Products',
          };
        @endphp
        <div class="section-head sf-products-head">
          <div>
            <p class="eyebrow">02 / Daily kitchen staples</p>
            <h2 id="product-heading" class="section-title">{{ $productHeadingLabel }}</h2>
          </div>
          <div class="sf-toolbar" role="group" aria-label="Product filters" data-testid="desktop-filter-toolbar">
            <div class="sf-toolbar__search">
              <span class="sf-toolbar__search-icon" aria-hidden="true"><span data-icon="search" data-icon-class="icon-4"></span></span>
              <input
                type="text"
                inputmode="search"
                enterkeyhint="search"
                id="desktop-catalogue-search"
                placeholder="Search produce…"
                aria-label="Search produce"
                value="{{ $search }}"
                autocomplete="off"
                data-testid="catalogue-search"
                data-sf-desktop-search
              >
              <button type="button" class="sf-toolbar__clear" data-sf-desktop-clear aria-label="Clear search" @if ($search === '') hidden @endif>×</button>
            </div>
            <div
              class="product-tools__sort sf-toolbar__sort"
              data-sort-dropdown
              data-current-sort="{{ $sort }}"
            >
              <span class="sr-only" id="catalogue-sort-label">Sort:</span>
              <button
                type="button"
                class="product-tools__sort-trigger sf-toolbar__sort-trigger"
                data-sort-trigger
                data-testid="catalogue-sort"
                aria-haspopup="listbox"
                aria-expanded="false"
                aria-controls="catalogue-sort-listbox"
                aria-labelledby="catalogue-sort-label catalogue-sort-value"
              >
                <span data-sort-value id="catalogue-sort-value">{{ $sortLabels[$sort] ?? 'Featured' }}</span>
                <span class="product-tools__sort-chevron" aria-hidden="true"><span data-icon="chevron-right" data-icon-class="icon-3"></span></span>
              </button>
              <ul
                id="catalogue-sort-listbox"
                class="product-tools__sort-menu"
                role="listbox"
                aria-labelledby="catalogue-sort-label"
                data-sort-menu
                hidden
              >
                @foreach ($sortLabels as $value => $label)
                  <li role="option" data-sort-option="{{ $value }}" aria-selected="{{ $sort === $value ? 'true' : 'false' }}" tabindex="-1">
                    <span>{{ $label }}</span>
                    <span class="product-tools__sort-check" aria-hidden="true"><span data-icon="check" data-icon-class="icon-3"></span></span>
                  </li>
                @endforeach
              </ul>
              {{-- Keep native select hidden for accessibility/compatibility. --}}
              <select class="sr-only" tabindex="-1" aria-hidden="true" data-sort-native data-native>
                @foreach ($sortLabels as $value => $label)
                  <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                @endforeach
              </select>
            </div>
            <button
              type="button"
              class="sf-toolbar__filter-btn"
              data-sf-open-filter
              aria-haspopup="dialog"
              aria-expanded="false"
              aria-controls="sf-filter-sheet"
              data-testid="desktop-filter-btn"
            >
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" x2="20" y1="6" y2="6"/><line x1="7" x2="17" y1="12" y2="12"/><line x1="10" x2="14" y1="18" y2="18"/></svg>
              <span>Filter</span>
              <span class="mobile-filter-dot sf-filter-dot" data-sf-filter-dot data-testid="desktop-filter-dot" @if (! $hasMobileFilters) hidden @endif><span class="sr-only">filters applied</span></span>
            </button>
          </div>
        </div>
        <div class="mobile-filter-bar" data-testid="mobile-filter-bar">
          <div class="mobile-filter-row">
            <div class="mobile-filter-search">
              <span data-icon="search" data-icon-class="icon-4"></span>
              <input
                type="text"
                inputmode="search"
                enterkeyhint="search"
                id="mobile-catalogue-search"
                data-m-cat-search
                placeholder="Search produce..."
                aria-label="Search produce"
                value="{{ $search }}"
                autocomplete="off"
              >
              <button type="button" class="mobile-filter-search__clear" data-m-cat-search-clear aria-label="Clear search" @if ($search === '') hidden @endif>×</button>
            </div>
            <button type="button" class="mobile-icon-btn" data-sf-open-sort aria-haspopup="dialog" aria-expanded="false" aria-controls="sf-sort-sheet" aria-label="Sort" data-testid="mobile-sort-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 16 4 4 4-4"/><path d="M7 20V4"/><path d="m21 8-4-4-4 4"/><path d="M17 4v16"/></svg>
              <span class="mobile-icon-btn__label">Sort</span>
            </button>
            <button type="button" class="mobile-icon-btn mobile-icon-btn--filter" data-sf-open-filter aria-haspopup="dialog" aria-expanded="false" aria-controls="sf-filter-sheet" aria-label="Filter" data-testid="mobile-filter-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" x2="20" y1="6" y2="6"/><line x1="7" x2="17" y1="12" y2="12"/><line x1="10" x2="14" y1="18" y2="18"/></svg>
              <span class="mobile-icon-btn__label">Filter</span>
              <span class="mobile-filter-dot sf-filter-dot" data-m-filter-dot data-sf-filter-dot data-testid="mobile-filter-dot" @if (! $hasMobileFilters) hidden @endif><span class="sr-only">filters applied</span></span>
            </button>
          </div>
        </div>
        <div id="mobile-applied-filters" class="mobile-applied-filters sf-applied-filters" data-testid="mobile-applied-filters" @if (! $hasMobileFilters) hidden @endif>
          @if ($filter !== 'all' && isset($chipLabels[$filter]))
            <span class="mobile-applied-pill" data-m-pill-chip="{{ $filter }}">
              <span>{{ $chipLabels[$filter] }}</span>
              <button type="button" data-m-clear-chip aria-label="Remove {{ $chipLabels[$filter] }} filter">×</button>
            </span>
          @endif
          @if ($category !== '')
            <span class="mobile-applied-pill" data-m-pill-cat="{{ $category }}">
              <span>{{ $activeCatLabel }}</span>
              <button type="button" data-m-clear-cat aria-label="Remove {{ $activeCatLabel }} filter">×</button>
            </span>
          @endif
        </div>

        <div id="sf-filter-sheet" class="sf-sheet" role="dialog" aria-modal="true" aria-labelledby="sf-filter-sheet-title" data-testid="sf-filter-sheet" wire:ignore hidden>
          <div class="sf-sheet__backdrop" data-sf-close-sheet="filter"></div>
          <div class="sf-sheet__panel" tabindex="-1">
            <span class="sf-sheet__arrow" aria-hidden="true"></span>
            <div class="sf-sheet__head">
              <span class="sf-sheet__grab" aria-hidden="true"></span>
              <h2 id="sf-filter-sheet-title">Filters</h2>
              <button type="button" class="sf-sheet__close" data-sf-close-sheet="filter" aria-label="Close filters">×</button>
            </div>
            <div class="sf-sheet__body">
              <div class="sf-sheet__group">
                <h3>Quick filters</h3>
                <div class="sf-sheet__pills">
                  <button type="button" class="sf-pill" data-draft-filter="all" data-testid="catalogue-filter-all" aria-pressed="{{ $filter === 'all' ? 'true' : 'false' }}">All</button>
                  <button type="button" class="sf-pill" data-draft-filter="naati" aria-pressed="{{ $filter === 'naati' ? 'true' : 'false' }}">Naati Specials</button>
                  <button type="button" class="sf-pill" data-draft-filter="under50" aria-pressed="{{ $filter === 'under50' ? 'true' : 'false' }}">Under ₹50</button>
                  <button type="button" class="sf-pill" data-draft-filter="offers" aria-pressed="{{ $filter === 'offers' ? 'true' : 'false' }}">Offers</button>
                </div>
              </div>
              @if ($catalogueCategories->isNotEmpty())
                <div class="sf-sheet__group">
                  <h3>Category</h3>
                  <div class="sf-sheet__pills">
                    <button type="button" class="sf-pill" data-draft-category="" aria-pressed="{{ $category === '' ? 'true' : 'false' }}">All categories</button>
                    @foreach ($catalogueCategories as $mc)
                      <button type="button" class="sf-pill" data-draft-category="{{ $mc['slug'] }}" aria-pressed="{{ $category === $mc['slug'] ? 'true' : 'false' }}">{{ $mc['name'] }}</button>
                    @endforeach
                  </div>
                </div>
              @endif
            </div>
            <div class="sf-sheet__foot">
              <button type="button" class="sf-sheet__clear" data-sf-draft-clear>Clear all</button>
              <button type="button" class="sf-sheet__apply" data-sf-draft-apply>Apply</button>
            </div>
          </div>
        </div>

        <div id="sf-sort-sheet" class="sf-sheet" role="dialog" aria-modal="true" aria-labelledby="sf-sort-sheet-title" data-testid="sf-sort-sheet" wire:ignore hidden>
          <div class="sf-sheet__backdrop" data-sf-close-sheet="sort"></div>
          <div class="sf-sheet__panel" tabindex="-1">
            <div class="sf-sheet__head">
              <span class="sf-sheet__grab" aria-hidden="true"></span>
              <h2 id="sf-sort-sheet-title">Sort by</h2>
              <button type="button" class="sf-sheet__close" data-sf-close-sheet="sort" aria-label="Close sort">×</button>
            </div>
            <div class="sf-sheet__body">
              <div class="sf-sort-list" role="radiogroup" aria-label="Sort by">
                @foreach ([
                  'featured' => 'Featured',
                  'name_asc' => 'Name A–Z',
                  'name_desc' => 'Name Z–A',
                  'price_asc' => 'Price low to high',
                  'price_desc' => 'Price high to low',
                  'discount_desc' => 'Biggest discount',
                ] as $value => $label)
                  <button type="button" role="radio" class="sf-sort-option" data-sf-sort-pick="{{ $value }}" aria-checked="{{ $sort === $value ? 'true' : 'false' }}">
                    <span>{{ $label }}</span>
                    <span class="sf-sort-check" aria-hidden="true">✓</span>
                  </button>
                @endforeach
              </div>
            </div>
          </div>
        </div>

        <p id="catalogue-fuzzy-note" class="catalogue-fuzzy-note" role="status" wire:ignore hidden></p>
        <p id="catalogue-error-note" class="catalogue-error-note" role="alert" wire:ignore hidden>
          Couldn't load products right now. <button type="button" data-cat-retry>Try again</button>
        </p>
        @php
          $hasActiveCatalogueFilter = ($filter !== 'all') || ($category !== '') || ($search !== '') || ($sort !== 'featured');
          $catalogueCount = (int) ($catalogueMeta['count'] ?? 0);
        @endphp
        <div id="product-grid" class="product-grid" wire:ignore data-testid="catalogue-product-grid" aria-busy="false" @if ($catalogueCount === 0) hidden @endif></div>
        <div
          id="catalogue-empty"
          class="catalogue-empty"
          role="status"
          aria-live="polite"
          data-testid="catalogue-empty"
          @if ($catalogueCount > 0) hidden @endif
        >
          <span class="catalogue-empty__icon" aria-hidden="true">
            <span data-icon="search" data-icon-class="icon-5"></span>
          </span>
          <h3 class="catalogue-empty__title" data-empty-title>
            {{ $hasActiveCatalogueFilter ? 'No products match your filters' : 'No products available right now. Please check back soon.' }}
          </h3>
          <p class="catalogue-empty__desc" data-empty-desc @if (! $hasActiveCatalogueFilter) hidden @endif>
            Try a different category or search term.
          </p>
          <button
            type="button"
            class="catalogue-empty__btn"
            data-cat-clear-filters
            data-empty-clear
            @if (! $hasActiveCatalogueFilter || $catalogueCount > 0) hidden @endif
          >
            Clear filters
          </button>
        </div>
        @php
          $pg = $pagination ?? ['page' => 1, 'per_page' => 12, 'total' => count($catalogueProducts), 'last_page' => 1, 'from' => 0, 'to' => 0];
          $pgPage = (int) ($pg['page'] ?? 1);
          $pgLast = (int) ($pg['last_page'] ?? 1);
          $pgTotal = (int) ($pg['total'] ?? 0);
          $pgFrom = (int) ($pg['from'] ?? 0);
          $pgTo = (int) ($pg['to'] ?? 0);
          $pgHref = static function (int $target) use ($filter, $category, $search, $sort): string {
              $q = array_filter([
                  'page' => $target > 1 ? $target : null,
                  'filter' => $filter !== 'all' ? $filter : null,
                  'category' => $category !== '' ? $category : null,
                  'q' => $search !== '' ? $search : null,
                  'sort' => $sort !== 'featured' ? $sort : null,
              ], static fn ($v) => $v !== null);
              return $q === [] ? '/' : '/?'.http_build_query($q);
          };
          $pgPages = [];
          if ($pgLast > 1) {
              $candidates = array_unique(array_merge([1, $pgLast], range(max(1, $pgPage - 1), min($pgLast, $pgPage + 1))));
              sort($candidates);
              $pgPages = $candidates;
          }
        @endphp
        <div
          id="catalogue-pagination-wrap"
          class="catalogue-pagination-wrap"
          data-testid="catalogue-pagination-wrap"
          wire:ignore
          @if ($pgLast <= 1) hidden @endif
        >
          <p
            id="catalogue-results-summary"
            class="muted catalogue-results-summary"
            aria-live="polite"
            data-testid="catalogue-results-summary"
          >
            @if ($pgTotal > 0)
              Showing {{ $pgFrom }}–{{ $pgTo }} of {{ $pgTotal }} products
            @else
              Showing 0 products
            @endif
          </p>
          <nav
            id="catalogue-pagination"
            class="catalogue-pagination"
            aria-label="Product pagination"
            data-testid="catalogue-pagination"
          >
            @if ($pgLast > 1)
              <a
                class="pg-btn pg-btn--nav{{ $pgPage <= 1 ? ' is-disabled' : '' }}"
                href="{{ $pgHref(max(1, $pgPage - 1)) }}"
                data-pg-page="{{ max(1, $pgPage - 1) }}"
                @if ($pgPage <= 1) aria-disabled="true" tabindex="-1" @endif
                aria-label="Previous page"
              >
                <span data-icon="chevron-left" data-icon-class="icon-4"></span>
                <span>Prev</span>
              </a>
              <span class="pg-numbers">
                @php $prevNum = 0; @endphp
                @foreach ($pgPages as $num)
                  @if ($prevNum > 0 && $num - $prevNum > 1)
                    <span class="pg-ellipsis" aria-hidden="true">…</span>
                  @endif
                  <a
                    class="pg-btn{{ $num === $pgPage ? ' is-active' : '' }}"
                    href="{{ $pgHref($num) }}"
                    data-pg-page="{{ $num }}"
                    @if ($num === $pgPage) aria-current="page" @endif
                  >{{ $num }}</a>
                  @php $prevNum = $num; @endphp
                @endforeach
              </span>
              <span class="pg-mobile-status">Page {{ $pgPage }} of {{ $pgLast }}</span>
              <a
                class="pg-btn pg-btn--nav{{ $pgPage >= $pgLast ? ' is-disabled' : '' }}"
                href="{{ $pgHref(min($pgLast, $pgPage + 1)) }}"
                data-pg-page="{{ min($pgLast, $pgPage + 1) }}"
                @if ($pgPage >= $pgLast) aria-disabled="true" tabindex="-1" @endif
                aria-label="Next page"
              >
                <span>Next</span>
                <span data-icon="chevron-right" data-icon-class="icon-4"></span>
              </a>
            @endif
          </nav>
        </div>
        {{-- Server-rendered mirror for tests and no-JS readers; visually hidden when JS paints the grid. --}}
        <ul class="sr-only" data-testid="catalogue-product-list">
          @foreach ($catalogueProducts as $product)
            <li data-testid="catalogue-product-{{ $product['slug'] }}">
              <a href="{{ route('storefront.product', ['id' => $product['slug']]) }}">{{ $product['name'] }}</a>
              <span data-price-paise="{{ $product['selling_price_paise'] }}">₹{{ $product['price'] }}</span>
              @if (! empty($product['availableSizesLabel']))
                <span data-testid="catalogue-product-sizes-{{ $product['slug'] }}">{{ $product['availableSizesLabel'] }}</span>
              @endif
            </li>
          @endforeach
        </ul>
      </section>

      <section id="seasonal" class="seasonal scroll-target">
        <img class="seasonal__photo" src="{{ asset('storefront/assets/images/seasonal.jpg') }}" alt="" loading="lazy" width="1200" height="800">
        <div class="seasonal__copy">
          <span class="seasonal__badge">Seasonal Harvest</span>
          <h2 class="section-title">Seasonal Vegetables at Peak Nutrition</h2>
          <p>Enjoy naturally ripened seasonal favourites—from tender avarekalu to sweet winter carrots—grown without artificial ripening.</p>
          <a class="btn-on-photo" href="#products">Explore Seasonal <span data-icon="arrow-right" data-icon-class="icon-4"></span></a>
        </div>
      </section>

      @if ($hasWeeklyBaskets)
      <section id="baskets" class="section-block scroll-target" aria-labelledby="basket-heading" data-testid="weekly-baskets">
        <div class="section-head">
          <div>
            <p class="eyebrow">04 / Curated subscriptions</p>
            <h2 id="basket-heading" class="section-title">Weekly Vegetable Baskets</h2>
          </div>
          <p class="section-lede">Pre-packed weekly assortments tailored for Indian home cooking. Save on curated farm baskets.</p>
        </div>

        @if (($basketFlash ?? '') !== '')
          <div class="status-note" data-testid="weekly-basket-flash" data-tone="{{ $basketFlashTone }}">
            <p>{{ $basketFlash }}</p>
          </div>
        @endif

        <div class="basket-grid">
          @foreach ($weeklyBaskets as $basket)
            <article class="basket-card" wire:key="weekly-basket-card-{{ $basket['id'] }}" data-testid="weekly-basket-card-{{ $basket['id'] }}">
              <button
                type="button"
                class="basket-card__media"
                data-wb-open="{{ $basket['id'] }}"
                aria-label="View details for {{ $basket['name'] }}"
              >
                <img src="{{ $basket['img'] }}" alt="{{ $basket['name'] }}" loading="lazy" width="800" height="450">
              </button>
              <span class="basket-card__badge">{{ $basket['component_count'] }} products</span>
              <h3>
                <button type="button" class="basket-card__title-btn" data-wb-open="{{ $basket['id'] }}">
                  {{ $basket['name'] }}
                </button>
              </h3>
              <p>{{ $basket['description'] }}</p>
              @if (! empty($basket['preview_images']))
                <ul class="basket-card__previews" aria-hidden="true">
                  @foreach ($basket['preview_images'] as $preview)
                    <li><img src="{{ $preview }}" alt="" loading="lazy" width="48" height="48"></li>
                  @endforeach
                </ul>
              @endif
              <div class="basket-card__buy">
                <p>
                  <b>₹{{ $basket['price'] }}</b>
                  @if (! empty($basket['mrp']) && $basket['mrp'] > $basket['price'])
                    <s>₹{{ $basket['mrp'] }}</s>
                  @endif
                </p>
                @auth
                  @php
                    $bQty = (int) (($basketQtyMap ?? [])[(int) $basket['id']] ?? 0);
                  @endphp
                  <div class="basket-card__action" data-basket-action="{{ $basket['id'] }}">
                    @if ($bQty > 0)
                      <div class="product-card__stepper" data-testid="weekly-basket-stepper-{{ $basket['id'] }}">
                        <button type="button" aria-label="Remove one" data-basket-add="{{ $basket['id'] }}" data-delta="-1">
                          <x-storefront.icon name="minus" class="icon-3" />
                        </button>
                        <span aria-live="polite">{{ $bQty }}</span>
                        <button type="button" aria-label="Add one" data-basket-add="{{ $basket['id'] }}" data-delta="1">
                          <x-storefront.icon name="plus" class="icon-3" />
                        </button>
                      </div>
                    @else
                      <button type="button" class="product-card__add" data-basket-add="{{ $basket['id'] }}" data-delta="1" data-testid="weekly-basket-add-{{ $basket['id'] }}">
                        Add Basket
                      </button>
                    @endif
                  </div>
                @else
                  <a class="btn btn-primary" href="{{ route('login') }}" data-testid="weekly-basket-login-{{ $basket['id'] }}">Sign in to add</a>
                @endauth
              </div>
            </article>
          @endforeach
        </div>
      </section>
      @endif
    </div>
  </main>

  @if ($hasWeeklyBaskets)
    <script type="application/json" id="naati-weekly-baskets-data" wire:ignore>@json($weeklyBaskets)</script>
    <div
      id="weekly-basket-sheet"
      class="dialog wb-sheet"
      data-testid="weekly-basket-sheet"
      data-authenticated="{{ auth()->check() ? '1' : '0' }}"
      data-login-url="{{ route('login') }}"
      wire:ignore
      hidden
    >
      <button type="button" class="dialog__overlay" data-wb-close aria-label="Close basket details"></button>
      <div class="dialog__panel wb-sheet__panel" role="dialog" aria-modal="true" aria-labelledby="wb-sheet-title" tabindex="-1">
        <div class="wb-sheet__head" data-wb-handle>
          <span class="wb-sheet__grab" aria-hidden="true"></span>
          <span class="eyebrow eyebrow--primary">Weekly basket</span>
          <button type="button" class="wb-sheet__close" data-wb-close aria-label="Close" data-testid="wb-sheet-close">
            <x-storefront.icon name="x" class="icon-4" />
          </button>
        </div>
        <div class="wb-sheet__scroll" data-wb-scroll>
          <div class="weekly-basket-dialog__media">
            <img src="" alt="" data-wb-img>
          </div>
          <div class="weekly-basket-dialog__body">
            <h2 class="wb-sheet__title" id="wb-sheet-title" data-wb-title></h2>
            <div data-wb-desc-wrap hidden>
              <p class="wb-sheet__desc" data-wb-desc></p>
              <button type="button" class="wb-sheet__more" data-wb-more hidden>Read more</button>
            </div>
            <div class="weekly-basket-dialog__price">
              <b data-wb-price>₹0</b>
              <s data-wb-mrp hidden></s>
              <span class="weekly-basket-dialog__save" data-wb-save hidden></span>
            </div>
            <p class="weekly-basket-dialog__pack-label" data-wb-count-label>Included products</p>
            <ul class="weekly-basket-dialog__components" data-wb-components></ul>
          </div>
        </div>
        <div class="wb-sheet__footer" data-testid="wb-sheet-footer">
          <div class="wb-sheet__footer-price">
            <b data-wb-foot-price>₹0</b>
            <s data-wb-foot-mrp hidden></s>
          </div>
          <div class="basket-card__action" data-wb-action-slot></div>
        </div>
      </div>
    </div>
  @endif

  @if ($basketDetail)
    <div class="dialog weekly-basket-dialog" data-testid="weekly-basket-dialog" wire:key="weekly-basket-dialog-{{ $basketDetail['id'] }}">
      <button type="button" class="dialog__overlay" wire:click="closeBasketDetail" aria-label="Close basket details"></button>
      <div class="dialog__panel dialog__panel--wide weekly-basket-dialog__panel" role="dialog" aria-modal="true" aria-labelledby="weekly-basket-dialog-title">
        <button type="button" class="dialog__close" wire:click="closeBasketDetail" aria-label="Close" data-testid="weekly-basket-dialog-close">
          <x-storefront.icon name="x" class="icon-4" />
        </button>
        <div class="weekly-basket-dialog__media">
          <img src="{{ $basketDetail['img'] }}" alt="{{ $basketDetail['name'] }}">
        </div>
        <div class="weekly-basket-dialog__body">
          <p class="eyebrow eyebrow--primary">Weekly basket</p>
          <h2 class="dialog__title" id="weekly-basket-dialog-title" data-testid="weekly-basket-dialog-name">{{ $basketDetail['name'] }}</h2>
          @if ($basketDetail['description'] !== '')
            <p class="dialog__desc">{{ $basketDetail['description'] }}</p>
          @endif
          <div class="weekly-basket-dialog__price" data-testid="weekly-basket-dialog-price">
            <b>₹{{ $basketDetail['price'] }}</b>
            @if (! empty($basketDetail['mrp']) && $basketDetail['mrp'] > $basketDetail['price'])
              <s>₹{{ $basketDetail['mrp'] }}</s>
              <span class="weekly-basket-dialog__save">Save ₹{{ $basketDetail['savings'] }}</span>
            @endif
          </div>
          <p class="weekly-basket-dialog__pack-label">Included products</p>
          <ul class="weekly-basket-dialog__components" data-testid="weekly-basket-dialog-components">
            @foreach ($basketDetail['components'] as $component)
              <li>
                <img src="{{ $component['image_url'] }}" alt="" width="56" height="56" loading="lazy">
                <div>
                  <b>{{ $component['name'] }}</b>
                  <span>{{ $component['package_label'] }} × {{ $component['quantity'] }}</span>
                </div>
              </li>
            @endforeach
          </ul>
          <div class="dialog__footer">
            @auth
              @php
                $detailBasketQty = (int) (($basketQtyMap ?? [])[(int) $basketDetail['id']] ?? 0);
              @endphp
              <div class="basket-card__action" data-basket-action="{{ $basketDetail['id'] }}">
                @if ($detailBasketQty > 0)
                  <div class="product-card__stepper">
                    <button type="button" aria-label="Remove one" data-basket-add="{{ $basketDetail['id'] }}" data-delta="-1">
                      <x-storefront.icon name="minus" class="icon-3" />
                    </button>
                    <span aria-live="polite">{{ $detailBasketQty }}</span>
                    <button type="button" aria-label="Add one" data-basket-add="{{ $basketDetail['id'] }}" data-delta="1">
                      <x-storefront.icon name="plus" class="icon-3" />
                    </button>
                  </div>
                @else
                  <button type="button" class="btn btn-primary" data-basket-add="{{ $basketDetail['id'] }}" data-delta="1" data-testid="weekly-basket-dialog-add">
                    Add Basket
                    <x-storefront.icon name="plus" class="icon-3" />
                  </button>
                @endif
              </div>
            @else
              <a class="btn btn-primary" href="{{ route('login') }}">Sign in to add</a>
            @endauth
          </div>
        </div>
      </div>
    </div>
  @endif

  <section id="reasons" class="reasons" aria-labelledby="reasons-heading">
    <div class="wrap">
      <p class="eyebrow">{{ $hasWeeklyBaskets ? '05' : '04' }} / Our promise</p>
      <h2 id="reasons-heading" class="section-title">Why Choose {{ brand()->name() }}?</h2>
      <div class="reason-grid">
        <div class="reason">
          <span class="reason__icon"><span data-icon="sprout" data-icon-class="icon-5"></span></span>
          <h3>Directly Sourced from Local Farmers</h3>
          <p>Zero middlemen. Fair prices for Karnataka farmers and fresher harvests for your kitchen.</p>
        </div>
        <div class="reason">
          <span class="reason__icon"><span data-icon="leaf" data-icon-class="icon-5"></span></span>
          <h3>Fresh &amp; Carefully Selected Produce</h3>
          <p>Every batch is hand-sorted at dawn for colour, firmness, and natural aroma before dispatch.</p>
        </div>
        <div class="reason">
          <span class="reason__icon"><span data-icon="wheat" data-icon-class="icon-5"></span></span>
          <h3>Traditional Naati / Desi Varieties</h3>
          <p>Authentic heirloom seeds with rich taste—from tangy naati tomatoes to aromatic coriander.</p>
        </div>
        <div class="reason">
          <span class="reason__icon"><span data-icon="truck" data-icon-class="icon-5"></span></span>
          <h3>Convenient Home Delivery</h3>
          <p>Morning doorstep delivery in eco-friendly packaging so you never miss a fresh meal.</p>
        </div>
      </div>
    </div>
  </section>

  <section id="reviews" class="reviews" aria-labelledby="reviews-heading">
    <div class="wrap">
      <p class="eyebrow">06 / Community love</p>
      <h2 id="reviews-heading" class="section-title">Trusted by Bengaluru Kitchens</h2>
      <div class="review-grid">
        <figure class="review">
          <div class="review__stars" aria-hidden="true">
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
          </div>
          <blockquote>"The naati tomatoes and spinach taste just like what we used to get in my hometown. Everything arrives crisp by 7:30 AM."</blockquote>
          <figcaption>
            <span class="review__avatar">AK</span>
            <span><b>Ananya Kulkarni</b><span>Indiranagar, Bengaluru</span></span>
          </figcaption>
        </figure>
        <figure class="review">
          <div class="review__stars" aria-hidden="true">
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
          </div>
          <blockquote>"The Family Naati Basket has simplified our weekly grocery shopping. Zero plastic clutter and genuinely farm-fresh produce."</blockquote>
          <figcaption>
            <span class="review__avatar">RN</span>
            <span><b>Raghavendra Nair</b><span>Jayanagar, Bengaluru</span></span>
          </figcaption>
        </figure>
        <figure class="review">
          <div class="review__stars" aria-hidden="true">
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
            <span data-icon="star" data-icon-class="icon-4 icon-fill star"></span>
          </div>
          <blockquote>"Finally found tender drumsticks and desi brinjals that cook evenly and taste authentic. Highly recommend!"</blockquote>
          <figcaption>
            <span class="review__avatar">SM</span>
            <span><b>Shruthi Menon</b><span>Whitefield, Bengaluru</span></span>
          </figcaption>
        </figure>
      </div>
    </div>
  </section>

  @if (\App\Services\SubscriptionSettings::isAvailableForCustomers())
    @php
      $homeSubFromPaise = \App\Services\SubscriptionSettings::fromPricePaise();
    @endphp
    <section class="wrap" style="padding-block: 24px;" data-testid="home-subscribe-cta">
      <div class="home-sub-cta" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:16px;padding:24px 28px;border-radius:20px;background:linear-gradient(135deg,var(--primary,#1b4332),#2d6a4f);color:#fff;">
        <div>
          <p class="eyebrow" style="color:#d8f3dc;">Daily Fresh Basket</p>
          <h2 style="font-size:1.5rem;margin:4px 0 6px;color:#fff;">Fresh vegetables delivered every day</h2>
          <p style="margin:0;color:rgba(255,255,255,.9);">
            {{ \App\Services\SubscriptionSettings::planDays() }} daily deliveries
            @if ($homeSubFromPaise !== null)
              · From <strong>₹{{ number_format($homeSubFromPaise / 100, 0) }}</strong>
            @endif
          </p>
        </div>
        <a href="{{ route('storefront.subscribe') }}" class="btn" style="background:#fff;color:var(--primary,#1b4332);font-weight:700;">Subscribe</a>
      </div>
    </section>
  @endif

  @include('storefrontend.partials.footer')
  
</div>
