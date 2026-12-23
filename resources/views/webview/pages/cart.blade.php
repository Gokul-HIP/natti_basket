@php
    $fmt = [\App\Livewire\Webview\Concerns\InteractsWithWebview::class, 'formatPaise'];
    $lines = $summary['lines'] ?? [];
    $basketLines = $summary['basket_lines'] ?? [];
    $hasLines = (bool) ($totals['has_lines'] ?? false);
    $itemCount = (int) ($totals['total_quantity'] ?? 0);
    $delivery = $totals['delivery'] ?? [];
    $giftCards = $gifts['gifts'] ?? [];
@endphp
<div>
    <main id="main" data-testid="cart-main">
        <div class="wrap page-pad">
            <div class="page-head">
                <div>
                    <p class="eyebrow eyebrow--primary">Farm-to-kitchen order</p>
                    <h1 class="display-title">My Basket</h1>
                </div>
                @if ($itemCount > 0)
                    <span class="count-chip">
                        @include('webview.partials.icon', ['name' => 'check-circle-2', 'class' => 'icon-4 icon-fill'])
                        {{ $itemCount }} {{ $itemCount === 1 ? 'item' : 'items' }} harvested this morning
                    </span>
                @endif
            </div>

            @if ($flashMessage !== '')
                <p class="status-note" role="status">
                    @include('webview.partials.icon', ['name' => 'info', 'class' => 'icon-4'])
                    {{ $flashMessage }}
                </p>
            @endif

            @if ($summary['has_stock_issue'] ?? false)
                <div class="stock-banner" role="alert" data-testid="cart-stock-banner">
                    @include('webview.partials.icon', ['name' => 'alert-triangle', 'class' => 'icon-4'])
                    <div>
                        <b>Some items are not available in the quantity you chose</b>
                        @foreach ($summary['stock_messages'] as $stockMessage)
                            <p>{{ $stockMessage }}</p>
                        @endforeach
                        <p><b>{{ \App\Services\CartAvailabilityService::HINT }}.</b></p>
                    </div>
                </div>
            @endif

            @if (! $hasLines)
                <section class="empty">
                    <span class="empty-icon">
                        @include('webview.partials.icon', ['name' => 'shopping-bag', 'class' => 'icon-5'])
                    </span>
                    <h2>Your basket is empty</h2>
                    <p>Looks like you haven't added any farm-fresh produce yet. Explore today's harvest to fill your basket.</p>
                    <a class="btn btn-primary" href="{{ route('whatsapp.webview.home') }}">Browse Fresh Produce</a>
                </section>
            @else
                <div class="cart-layout">
                    <div class="stack">
                        @foreach ($lines as $line)
                            @include('webview.partials.cart-line', ['line' => $line, 'isBasket' => false])
                        @endforeach

                        @foreach ($basketLines as $basketLine)
                            @include('webview.partials.cart-line', ['line' => $basketLine, 'isBasket' => true])
                        @endforeach
                    </div>

                    <aside class="summary-card" data-testid="order-summary">
                        <h2>Order Summary</h2>
                        <dl class="summary-rows">
                            <div>
                                <dt>Subtotal</dt>
                                <dd>{{ $fmt((int) $totals['merchandise_subtotal_paise']) }}</dd>
                            </div>
                            @if ((int) ($totals['deal_discount_paise'] ?? 0) > 0)
                                <div>
                                    <dt>Deal Savings</dt>
                                    <dd class="text-primary">-{{ $fmt((int) $totals['deal_discount_paise']) }}</dd>
                                </div>
                            @endif
                            @if ((int) ($totals['coupon_discount_paise'] ?? 0) > 0)
                                <div>
                                    <dt>Coupon ({{ $totals['applied_coupon_code'] }})</dt>
                                    <dd class="text-primary">-{{ $fmt((int) $totals['coupon_discount_paise']) }}</dd>
                                </div>
                            @endif
                            <div>
                                <dt>Delivery Charges</dt>
                                <dd class="{{ ($delivery['is_free'] ?? false) ? 'text-primary' : '' }}">
                                    @if (! ($delivery['is_configured'] ?? false))
                                        {{ $delivery['label'] ?? 'Add a delivery address' }}
                                    @elseif ($delivery['is_free'] ?? false)
                                        Free
                                    @else
                                        {{ $fmt((int) $totals['delivery_paise']) }}
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        <x-cashback-hint :hint="$cashbackHint" />

                        @if ($totals['below_minimum'])
                            <div class="min-note" data-testid="cart-minimum-note">
                                @include('webview.partials.icon', ['name' => 'info', 'class' => 'icon-4 icon-fill'])
                                <div>
                                    <b>Minimum Order: {{ $fmt((int) $totals['minimum_order_value_paise']) }}</b>
                                    <p>Add {{ $fmt((int) $totals['remaining_to_minimum_paise']) }} more to place your farm order.</p>
                                </div>
                            </div>
                        @endif

                        @if (($summary['has_unavailable'] ?? false) && ! ($summary['has_stock_issue'] ?? false))
                            <div class="min-note">
                                @include('webview.partials.icon', ['name' => 'alert-triangle', 'class' => 'icon-4'])
                                <div>
                                    <b>Unavailable items in basket</b>
                                    <p>Please remove unavailable items to proceed to checkout.</p>
                                </div>
                            </div>
                        @endif

                        @if ($summary['has_stock_issue'] ?? false)
                            <p class="field-error" role="status" data-testid="cart-stock-hint">{{ \App\Services\CartAvailabilityService::HINT }}</p>
                        @endif

                        <div class="summary-total">
                            <span>Total Amount</span>
                            <b data-testid="cart-total-amount">{{ $fmt((int) $totals['grand_total_paise']) }}</b>
                        </div>

                        <a
                            class="btn btn-primary btn-block{{ $checkoutBlocked ? ' is-disabled' : '' }}"
                            href="{{ route('whatsapp.webview.checkout') }}"
                            @if ($checkoutBlocked) aria-disabled="true" @endif
                            data-testid="cart-proceed-checkout"
                        >
                            Proceed to Checkout
                            @include('webview.partials.icon', ['name' => 'arrow-right', 'class' => 'icon-4'])
                        </a>

                        <a class="continue-link" href="{{ route('whatsapp.webview.home') }}">
                            @include('webview.partials.icon', ['name' => 'arrow-left', 'class' => 'icon-3'])
                            Continue Shopping
                        </a>

                        <div class="summary-trust">
                            <span>@include('webview.partials.icon', ['name' => 'check', 'class' => 'icon-3']) Morning Harvested</span>
                            <span>@include('webview.partials.icon', ['name' => 'check', 'class' => 'icon-3']) Zero Chemical Residue</span>
                        </div>
                    </aside>

                    <div class="stack">
                        @if ($giftCards !== [])
                            <section class="gift-panel" data-testid="cart-gift-panel">
                                <div class="gift-head">
                                    <div class="gift-head__copy">
                                        <h2>
                                            @include('webview.partials.icon', ['name' => 'gift', 'class' => 'icon-5'])
                                            Free Gifts for You <span>Spend &amp; Unlock</span>
                                        </h2>
                                        <p class="gift-head__lede">Add fresh native veggies to your basket and unlock authentic farm rewards!</p>
                                    </div>
                                    <p class="gift-msg"><span></span>{{ $gifts['message'] ?? '' }}</p>
                                </div>

                                <div class="gift-track" style="--progress:{{ (float) ($gifts['progress_percent'] ?? 0) }}%">
                                    <ol>
                                        @foreach ($giftCards as $idx => $gift)
                                            @php
                                                $align = $idx === 0 ? 'start' : ($idx === count($giftCards) - 1 ? 'end' : 'center');
                                                $done = (bool) ($gift['unlocked'] ?? false);
                                                $current = ! $done && ((int) ($gifts['next_threshold_paise'] ?? 0) === (int) $gift['threshold_paise']);
                                            @endphp
                                            <li class="align-{{ $align }}">
                                                <span class="gift-node {{ $done ? 'is-done' : ($current ? 'is-current' : '') }}">
                                                    @include('webview.partials.icon', ['name' => $done ? 'check' : 'lock', 'class' => 'icon-4'])
                                                </span>
                                                <b>{{ $fmt((int) $gift['threshold_paise']) }}</b>
                                                <span>{{ $done ? 'Unlocked' : 'Gift #'.($idx + 1) }}</span>
                                            </li>
                                        @endforeach
                                    </ol>
                                </div>

                                <div class="gift-grid">
                                    @foreach ($giftCards as $gift)
                                        @php
                                            $unlocked = (bool) ($gift['unlocked'] ?? false);
                                            $claimed = (bool) ($gift['claimed'] ?? false);
                                            $canClaim = (bool) ($gift['can_claim'] ?? false);
                                            $giftImg = ($gift['image_url'] ?? '') === \App\Services\StorefrontCatalogueService::FALLBACK_IMAGE
                                                ? asset('webview/images/hero-basket.jpg')
                                                : ($gift['image_url'] ?? asset('webview/images/hero-basket.jpg'));
                                        @endphp
                                        <article class="gift-card{{ $unlocked ? ' is-open' : '' }}" wire:key="webview-gift-{{ $gift['rule_id'] }}">
                                            <div class="gift-card__media">
                                                <img src="{{ $giftImg }}" alt="{{ $gift['name'] }}" class="{{ $unlocked ? '' : 'is-muted' }}">
                                                <span>
                                                    @if ($unlocked)
                                                        <i></i> {{ $claimed ? 'Claimed' : 'Unlocked' }}
                                                    @else
                                                        @include('webview.partials.icon', ['name' => 'lock', 'class' => 'icon-3'])
                                                        Locked • Add {{ $fmt((int) $gift['remaining_paise']) }} more
                                                    @endif
                                                </span>
                                            </div>
                                            <h3>{{ $gift['name'] }}</h3>
                                            <p class="muted">{{ $gift['description'] }}</p>
                                            <p>
                                                @if ($gift['mrp_paise'] !== null)
                                                    <s class="muted">{{ $fmt((int) $gift['mrp_paise']) }}</s>
                                                @endif
                                                <b class="{{ $unlocked ? 'text-primary' : '' }}">
                                                    {{ $unlocked ? 'FREE (₹0)' : 'FREE at '.$fmt((int) $gift['threshold_paise']) }}
                                                </b>
                                            </p>
                                            @if ($claimed)
                                                <button type="button" disabled>
                                                    @include('webview.partials.icon', ['name' => 'check', 'class' => 'icon-3'])
                                                    Added to Basket
                                                </button>
                                            @elseif ($canClaim)
                                                <button type="button" wire:click="claimGift({{ (int) $gift['rule_id'] }})">
                                                    Claim Gift
                                                    @include('webview.partials.icon', ['name' => 'plus', 'class' => 'icon-3'])
                                                </button>
                                            @else
                                                <button type="button" disabled>
                                                    {{ $unlocked ? 'Currently Out of Stock' : 'Unlock at '.$fmt((int) $gift['threshold_paise']) }}
                                                </button>
                                            @endif
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if ($suggestions !== [])
                            <section class="last-minute" aria-labelledby="last-minute-heading" data-testid="last-minute-additions">
                                <h2 id="last-minute-heading">Last Minute Additions</h2>
                                <p class="last-minute__lede">Fresh picks to complete today's basket before checkout.</p>
                                <ul>
                                    @foreach ($suggestions as $item)
                                        @php
                                            $lmImg = ($item['img'] ?? '') === \App\Services\StorefrontCatalogueService::FALLBACK_IMAGE
                                                ? asset('webview/images/hero-basket.jpg')
                                                : ($item['img'] ?? asset('webview/images/hero-basket.jpg'));
                                            $lmPkgId = (int) ($item['defaultPackageId'] ?? 0);
                                        @endphp
                                        @if ($lmPkgId > 0)
                                            <li wire:key="webview-lma-{{ $item['productId'] }}" data-testid="last-minute-card-{{ $item['slug'] }}">
                                                <span class="lm-photo">
                                                    <img src="{{ $lmImg }}" alt="{{ $item['name'] }}" loading="lazy">
                                                </span>
                                                <h3>{{ $item['name'] }}</h3>
                                                @if (! empty($item['blurb']))
                                                    <p class="lm-blurb">{{ $item['blurb'] }}</p>
                                                @endif
                                                <div class="lm-buy">
                                                    <div class="lm-price">
                                                        <b>{{ $fmt((int) $item['selling_price_paise']) }}</b>
                                                        <span>/{{ $item['unitLabel'] ?? $item['unit'] }}</span>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        wire:click="addSuggestion({{ (int) $item['productId'] }}, {{ $lmPkgId }})"
                                                        aria-label="Add {{ $item['name'] }} to basket"
                                                    >
                                                        Add
                                                        @include('webview.partials.icon', ['name' => 'plus', 'class' => 'icon-3'])
                                                    </button>
                                                </div>
                                            </li>
                                        @endif
                                    @endforeach
                                </ul>
                            </section>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </main>
</div>
