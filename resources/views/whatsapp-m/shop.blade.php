@extends('whatsapp-m.layout')

@section('content')
    @if (! empty($subBanner))
        @php
            $mHomeFromPaise = \App\Services\SubscriptionSettings::fromPricePaise();
        @endphp
        <div class="wrap">
            @if ($subBanner['mode'] === 'live')
                <a href="{{ mUrl('subscription', $mToken) }}" class="m-sub-banner" data-testid="m-home-subscription-banner" data-state="live" style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin:12px 0;padding:14px 16px;border-radius:16px;background:linear-gradient(145deg,#133a22,#1b4d2e);color:#fff;text-decoration:none;">
                    <div style="min-width:0;">
                        <p style="margin:0;font-weight:700;font-size:0.9rem;color:#fff;">
                            Daily Subscription · {{ $subBanner['status_label'] }}
                            @if (! empty($subBanner['paused_until']))
                                until {{ $subBanner['paused_until'] }}
                            @endif
                        </p>
                        <p style="margin:2px 0 0;font-size:0.78rem;color:#dcfce7;">
                            {{ $subBanner['delivered'] }} of {{ $subBanner['plan_days'] }} delivered
                            @if (! empty($subBanner['next_label']))
                                · Next: {{ $subBanner['next_label'] }}
                            @endif
                        </p>
                    </div>
                    <span style="flex:0 0 auto;padding:6px 12px;border-radius:999px;background:rgba(255,255,255,0.16);color:#fff;font-size:0.78rem;font-weight:700;">Manage</span>
                </a>
            @elseif ($subBanner['mode'] === 'pending_payment')
                <a href="{{ mUrl('subscription', $mToken) }}" class="m-sub-banner" data-testid="m-home-subscription-banner" data-state="pending_payment" style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin:12px 0;padding:14px 16px;border-radius:16px;background:linear-gradient(145deg,#133a22,#1b4d2e);color:#fff;text-decoration:none;">
                    <div>
                        <p style="margin:0;font-weight:700;font-size:0.92rem;color:#fff;">Daily Subscription</p>
                        <p style="margin:2px 0 0;font-size:0.8rem;color:#fde68a;">Payment pending — finish setup to start deliveries</p>
                    </div>
                    <span style="flex:0 0 auto;padding:7px 14px;border-radius:999px;background:#fff;color:#133a22;font-size:0.8rem;font-weight:700;">Complete payment</span>
                </a>
            @else
                <a href="{{ mUrl('subscription', $mToken) }}" class="m-sub-banner" data-testid="m-home-subscription-banner" data-state="pitch" style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin:12px 0;padding:16px 18px;border-radius:16px;background:linear-gradient(145deg,#133a22,#1b4d2e);color:#fff;text-decoration:none;">
                    <div>
                        <p style="margin:0;font-weight:700;font-size:0.96rem;color:#fff;">Daily Subscription</p>
                        <p style="margin:2px 0 0;font-size:0.8rem;color:#dcfce7;">
                            Fresh vegetables at your door every day
                            @if ($mHomeFromPaise !== null)
                                · From ₹{{ number_format($mHomeFromPaise / 100, 0) }} per month
                            @endif
                        </p>
                    </div>
                    <span style="flex:0 0 auto;padding:7px 14px;border-radius:999px;background:#fff;color:#133a22;font-size:0.8rem;font-weight:700;">View plan</span>
                </a>
            @endif
        </div>
    @endif
@php
    $fmt = [\App\Http\Controllers\WhatsAppMobileController::class, 'formatPaise'];
    $hasLines = (bool) ($totals['has_lines'] ?? false);
    $belowMin = (bool) ($totals['below_minimum'] ?? true);
    $locked = ! $hasLines || $belowMin;
    $minFormatted = $fmt((int) ($totals['minimum_order_value_paise'] ?? 0));
    $remFormatted = $fmt((int) ($totals['remaining_to_minimum_paise'] ?? 0));
    $qtyTotal = (int) ($totals['total_quantity'] ?? 0);
    if (! $hasLines) {
        $hint = 'Minimum order '.$minFormatted;
    } elseif ($belowMin) {
        $hint = 'Add '.$remFormatted.' more (min '.$minFormatted.')';
    } else {
        $hint = $qtyTotal.' '.($qtyTotal === 1 ? 'item' : 'items').' in basket';
    }
@endphp
<main id="main" class="home-main" data-testid="m-shop-page">
    <div class="wrap">
        <div id="catalog" aria-live="polite">
            <p class="catalog-empty" role="status" data-m-search-empty hidden></p>
            @if (! empty($basketCards))
                <section class="category" aria-labelledby="weekly-baskets-title" data-category="Weekly Baskets" data-testid="weekly-baskets">
                    <h2 class="category__title m-reveal" id="weekly-baskets-title">
                        Weekly Baskets
                        <span>{{ count($basketCards) }}</span>
                    </h2>
                    <div class="product-grid">
                        @foreach ($basketCards as $basket)
                            @php
                                $basketId = (int) $basket['id'];
                                $lineId = (int) ($basket['cart_line_id'] ?? 0);
                                $bQty = (int) ($basket['qty'] ?? 0);
                                $bInStock = (bool) ($basket['in_stock'] ?? false);
                                $bMaxUnits = (int) ($basket['max_units'] ?? 0);
                                $bImg = $basket['img'] ?? asset('webview/images/hero-basket.jpg');
                            @endphp
                            <article class="product-card basket-card m-reveal" data-testid="basket-card-{{ $basketId }}" data-m-basket-card="{{ $basketId }}" data-m-basket-max="{{ $bMaxUnits }}">
                                <div class="product-card__media m-parallax-frame" data-m-parallax>
                                    <img src="{{ $bImg }}" alt="{{ $basket['name'] }}" loading="lazy" width="640" height="480" draggable="false">
                                    @if (! empty($basket['savings_formatted']))
                                        <span class="basket-card__badge" data-testid="basket-card-saving-{{ $basketId }}">Save {{ $basket['savings_formatted'] }}</span>
                                    @endif
                                </div>

                                <h3>{{ $basket['name'] }}</h3>
                                <p class="product-card__meta">
                                    {{ $basket['component_count'] ?? 0 }} {{ ($basket['component_count'] ?? 0) === 1 ? 'item' : 'items' }}
                                    @if (! empty($basket['valid_until_label']))
                                        • Valid till {{ $basket['valid_until_label'] }}
                                    @endif
                                </p>
                                <p class="basket-card__includes">{{ $basket['includes_label'] ?? '' }}</p>

                                <div class="product-card__row">
                                    <div class="product-card__price">
                                        <b>{{ $basket['price_formatted'] }}</b>
                                        @if (! empty($basket['mrp_formatted']))
                                            <span class="product-card__mrp">{{ $basket['mrp_formatted'] }}</span>
                                        @endif
                                    </div>

                                    @if (! $bInStock)
                                        <button type="button" disabled class="product-card__stock">Out of Stock</button>
                                    @else
                                        <div class="product-card__stepper" data-m-basket-stepper="{{ $basketId }}" data-line-id="{{ $lineId }}" @if ($bQty < 1) hidden @endif>
                                            <button type="button" data-m-basket-delta="-1" data-basket-id="{{ $basketId }}" aria-label="Remove one {{ $basket['name'] }}">
                                                @include('webview.partials.icon', ['name' => 'minus', 'class' => 'icon-4'])
                                            </button>
                                            <span aria-live="polite" data-m-qty-val>{{ $bQty }}</span>
                                            <button type="button" data-m-basket-delta="1" data-basket-id="{{ $basketId }}" aria-label="Add one {{ $basket['name'] }}" @disabled($bQty >= $bMaxUnits)>
                                                @include('webview.partials.icon', ['name' => 'plus', 'class' => 'icon-4'])
                                            </button>
                                        </div>
                                        <button type="button" class="product-card__add" data-m-basket-add="{{ $basketId }}" aria-label="Add {{ $basket['name'] }} to basket" @if ($bQty > 0) hidden @endif>
                                            Add
                                        </button>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($sections === [] && empty($basketCards))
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
                    <section class="category" aria-labelledby="{{ $catId }}" data-category="{{ $section['name'] }}" data-testid="shop-section-{{ $section['slug'] }}">
                        <h2 class="category__title m-reveal" id="{{ $catId }}">
                            {{ $section['name'] }}
                            <span>{{ count($section['items']) }}</span>
                        </h2>
                        <div class="product-grid">
                            @foreach ($section['items'] as $product)
                                @php
                                    $productId = (int) $product['productId'];
                                    $packs = $product['packs'] ?? [];
                                    $selectedPack = $product['selectedPack'] ?? null;
                                    $packId = $selectedPack !== null ? (int) $selectedPack['id'] : 0;
                                    $inStock = $selectedPack !== null && (bool) ($selectedPack['inStock'] ?? false);
                                    $qty = $selectedPack !== null ? (int) ($selectedPack['qty'] ?? 0) : 0;
                                    $lineId = (int) ($selectedPack['cartLineId'] ?? 0);
                                    $maxUnits = $selectedPack !== null ? (int) ($selectedPack['maxUnits'] ?? 0) : 0;
                                    $priceLabel = $selectedPack['priceFormatted'] ?? $fmt((int) ($product['selling_price_paise'] ?? 0));
                                    $mrpLabel = $selectedPack['mrpFormatted'] ?? null;
                                    $unitLabel = $selectedPack['label'] ?? ($product['unitLabel'] ?? ($product['unit'] ?? 'kg'));
                                    $metaText = trim(($product['categoryName'] ?? '').' • '.$unitLabel, ' •');
                                @endphp
                                <article class="product-card m-reveal" data-testid="product-card-{{ $product['slug'] }}" data-m-product-card="{{ $productId }}" data-m-pack-id="{{ $packId }}" data-m-line-id="{{ $lineId }}" data-m-max-units="{{ $maxUnits }}">
                                    <div class="product-card__media m-parallax-frame" data-m-parallax>
                                        <img src="{{ $product['img'] }}" alt="{{ $product['name'] }}" loading="lazy" width="640" height="480" draggable="false">
                                    </div>

                                    <h3>{{ $product['name'] }}</h3>
                                    <p class="product-card__meta" data-m-meta>{{ $metaText }}</p>

                                    @if (count($packs) > 1)
                                        <div class="product-card__packs" role="group" aria-label="Package sizes for {{ $product['name'] }}">
                                            @foreach ($packs as $pack)
                                                <button
                                                    type="button"
                                                    class="product-card__pack-btn{{ (int) $pack['id'] === $packId ? ' is-active' : '' }}"
                                                    aria-pressed="{{ (int) $pack['id'] === $packId ? 'true' : 'false' }}"
                                                    data-m-select-pack
                                                    data-product-id="{{ $productId }}"
                                                    data-package-id="{{ (int) $pack['id'] }}"
                                                    data-label="{{ $pack['label'] }}"
                                                    data-price="{{ $pack['priceFormatted'] }}"
                                                    data-mrp="{{ $pack['mrpFormatted'] ?? '' }}"
                                                    data-in-stock="{{ ! empty($pack['inStock']) ? '1' : '0' }}"
                                                    data-max-units="{{ (int) ($pack['maxUnits'] ?? 0) }}"
                                                    data-qty="{{ (int) ($pack['qty'] ?? 0) }}"
                                                    data-line-id="{{ (int) ($pack['cartLineId'] ?? 0) }}"
                                                    data-category="{{ $product['categoryName'] ?? '' }}"
                                                >
                                                    {{ $pack['label'] }}
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="product-card__row">
                                        <div class="product-card__price">
                                            <b data-m-price>{{ $priceLabel }}</b>
                                            <span class="product-card__unit" data-m-unit>/ {{ $unitLabel }}</span>
                                            <span class="product-card__mrp" data-m-mrp @if ($mrpLabel === null) hidden @endif>{{ $mrpLabel }}</span>
                                        </div>

                                        @if (! $inStock || $packId <= 0)
                                            <button type="button" disabled class="product-card__stock" data-m-oos>Out of Stock</button>
                                        @else
                                            <div class="product-card__stepper" data-m-stepper @if ($qty < 1) hidden @endif>
                                                <button type="button" data-m-item-delta="-1" data-product-id="{{ $productId }}" data-package-id="{{ $packId }}" aria-label="Remove one {{ $product['name'] }}">
                                                    @include('webview.partials.icon', ['name' => 'minus', 'class' => 'icon-4'])
                                                </button>
                                                <span aria-live="polite" data-m-qty-val>{{ $qty }}</span>
                                                <button type="button" data-m-item-delta="1" data-product-id="{{ $productId }}" data-package-id="{{ $packId }}" aria-label="Add one {{ $product['name'] }}" @disabled($qty >= $maxUnits)>
                                                    @include('webview.partials.icon', ['name' => 'plus', 'class' => 'icon-4'])
                                                </button>
                                            </div>
                                            <button type="button" class="product-card__add" data-m-item-add data-product-id="{{ $productId }}" data-package-id="{{ $packId }}" aria-label="Add {{ $product['name'] }} to basket" @if ($qty > 0) hidden @endif>
                                                Add
                                            </button>
                                        @endif
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            @endif
        </div>
    </div>
</main>

<div id="cart-bar" class="cart-bar" role="region" aria-label="Basket total" data-testid="sticky-cart-bar">
    <div class="wrap cart-bar__inner">
        <div class="cart-bar__total">
            <span class="cart-bar__label">Total</span>
            <b data-testid="bar-total" data-m-bar-total>{{ $fmt((int) ($totals['grand_total_paise'] ?? 0)) }}</b>
            <small class="{{ $locked ? 'is-warn' : '' }}" data-m-bar-hint>{{ $hint }}</small>
        </div>

        <a class="cart-bar__cta" href="{{ mUrl('checkout', $mToken) }}" data-testid="proceed-checkout" data-m-bar-link @if ($locked) hidden @endif>
            Proceed to Checkout
            @include('webview.partials.icon', ['name' => 'arrow-right', 'class' => 'icon-4'])
        </a>
        <button type="button" class="cart-bar__cta" disabled aria-disabled="true" data-m-bar-disabled @if (! $locked) hidden @endif>
            Proceed to Checkout
        </button>
    </div>
</div>
@endsection
