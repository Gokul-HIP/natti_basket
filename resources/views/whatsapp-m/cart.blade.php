@extends('whatsapp-m.layout')

@section('content')
@php
    $fmt = [\App\Http\Controllers\WhatsAppMobileController::class, 'formatPaise'];
    $lines = $summary['lines'] ?? [];
    $basketLines = $summary['basket_lines'] ?? [];
    $hasLines = (bool) ($totals['has_lines'] ?? false);
    $itemCount = (int) ($totals['total_quantity'] ?? 0);
    $delivery = $totals['delivery'] ?? [];
    $giftCards = $gifts['gifts'] ?? [];
@endphp
<main id="main" data-testid="cart-main">
    <div class="wrap page-pad">
        <div class="page-head">
            <div>
                <p class="eyebrow eyebrow--primary">Farm-to-kitchen order</p>
                <h1 class="display-title">My Basket</h1>
            </div>
            <span class="count-chip" data-m-cart-chip @if ($itemCount < 1) hidden @endif>
                @include('webview.partials.icon', ['name' => 'check-circle-2', 'class' => 'icon-4 icon-fill'])
                <span data-m-cart-chip-text>{{ $itemCount }} {{ $itemCount === 1 ? 'item' : 'items' }} harvested this morning</span>
            </span>
        </div>

        <section class="plain-card empty-state" data-m-cart-empty @if ($hasLines) hidden @endif>
            <h2>Your basket is empty</h2>
            <p class="muted">Add farm-fresh vegetables to get started.</p>
            <a class="btn btn-primary" href="{{ mUrl('', $mToken) }}">Browse Fresh Produce</a>
        </section>

        @if ($hasLines)
            <div class="cart-layout" data-m-cart-body>
                <div class="stack">
                    @foreach ($lines as $line)
                        @php
                            $lineId = (int) $line['id'];
                            $qty = (int) ($line['quantity'] ?? 1);
                            $unitPaise = (int) ($line['unit_price_paise'] ?? 0);
                            $lineTotalPaise = (int) ($line['line_total_paise'] ?? ($unitPaise * $qty));
                            $imageUrl = $line['image_url'] ?? asset('webview/images/hero-basket.jpg');
                            if ($imageUrl === \App\Services\StorefrontCatalogueService::FALLBACK_IMAGE) {
                                $imageUrl = asset('webview/images/hero-basket.jpg');
                            }
                            $tag = (bool) ($line['is_deal'] ?? false) ? 'Deal of the Day' : ($line['category'] ?? 'Farm Fresh');
                        @endphp
                        <article class="cart-line" data-testid="cart-line-{{ $lineId }}" data-m-cart-line="{{ $lineId }}">
                            <img src="{{ $imageUrl }}" alt="{{ $line['name'] }}" width="96" height="96" loading="lazy">
                            <div class="cart-line__copy">
                                <span class="mini-tag">{{ $tag }}</span>
                                <h3 class="cart-line__name">{{ $line['name'] }}</h3>
                                <p class="cart-line__pack">{{ $line['package_label'] ?? '' }} • {{ $fmt($unitPaise) }}</p>
                                @if (! empty($line['availability_message']))
                                    <p class="field-error">{{ $line['availability_message'] }}</p>
                                @endif
                            </div>
                            <div class="cart-line__controls">
                                <div class="inline-stepper">
                                    <button type="button" data-m-cart-line-delta="-1" data-line-id="{{ $lineId }}" aria-label="Decrease">−</button>
                                    <span data-m-qty-val>{{ $qty }}</span>
                                    <button type="button" data-m-cart-line-delta="1" data-line-id="{{ $lineId }}" aria-label="Increase">+</button>
                                </div>
                                <strong class="cart-line__total" data-m-line-total>{{ $fmt($lineTotalPaise) }}</strong>
                                <button type="button" class="remove-btn" data-m-cart-line-remove="{{ $lineId }}" aria-label="Remove {{ $line['name'] }}">Remove</button>
                            </div>
                        </article>
                    @endforeach

                    @foreach ($basketLines as $bline)
                        @php
                            $bLineId = (int) $bline['id'];
                            $bQty = (int) ($bline['quantity'] ?? 1);
                            $bUnit = (int) ($bline['unit_price_paise'] ?? 0);
                            $bTotal = (int) ($bline['line_total_paise'] ?? ($bUnit * $bQty));
                            $bImg = $bline['image_url'] ?? asset('webview/images/hero-basket.jpg');
                            if ($bImg === \App\Services\StorefrontCatalogueService::FALLBACK_IMAGE) {
                                $bImg = asset('webview/images/hero-basket.jpg');
                            }
                        @endphp
                        <article class="cart-line" data-testid="cart-basket-line-{{ $bLineId }}" data-m-cart-basket-line="{{ $bLineId }}">
                            <img src="{{ $bImg }}" alt="{{ $bline['name'] ?? 'Weekly Basket' }}" width="96" height="96" loading="lazy">
                            <div class="cart-line__copy">
                                <span class="mini-tag">Weekly Basket</span>
                                <h3 class="cart-line__name">{{ $bline['name'] ?? 'Weekly Basket' }}</h3>
                                <p class="cart-line__pack">{{ $bline['item_count_label'] ?? 'Curated basket' }} • {{ $fmt($bUnit) }}</p>
                            </div>
                            <div class="cart-line__controls">
                                <div class="inline-stepper">
                                    <button type="button" data-m-cart-basket-delta="-1" data-line-id="{{ $bLineId }}" aria-label="Decrease">−</button>
                                    <span data-m-qty-val>{{ $bQty }}</span>
                                    <button type="button" data-m-cart-basket-delta="1" data-line-id="{{ $bLineId }}" aria-label="Increase">+</button>
                                </div>
                                <strong class="cart-line__total" data-m-line-total>{{ $fmt($bTotal) }}</strong>
                                <button type="button" class="remove-btn" data-m-cart-basket-remove="{{ $bLineId }}" aria-label="Remove basket">Remove</button>
                            </div>
                        </article>
                    @endforeach

                    @foreach ($claimedGifts ?? [] as $giftClaim)
                        <article class="cart-line cart-line--gift" data-testid="cart-gift-line-{{ (int) ($giftClaim['id'] ?? 0) }}">
                            <span class="review-line__thumb is-gift" aria-hidden="true">
                                <x-storefront.icon name="gift" class="icon-5" />
                            </span>
                            <div class="cart-line__copy">
                                <span class="mini-tag">Free gift</span>
                                <h3 class="cart-line__name">{{ $giftClaim['display_name'] ?? 'Free gift' }}</h3>
                                <p class="cart-line__pack">Unlocked free reward</p>
                            </div>
                            <div class="cart-line__controls">
                                <strong class="cart-line__total text-primary">FREE</strong>
                            </div>
                        </article>
                    @endforeach
                </div>

                <aside class="summary-card plain-card" data-testid="order-summary">
                    <h2>Order Summary</h2>
                    <dl class="summary-rows">
                        <div><dt>Items</dt><dd data-m-item-count>{{ $itemCount }}</dd></div>
                        <div><dt>Subtotal</dt><dd data-m-subtotal>{{ $fmt((int) $totals['merchandise_subtotal_paise']) }}</dd></div>
                        <div data-m-deal-row @if ((int) $totals['deal_discount_paise'] <= 0) hidden @endif><dt>Deals</dt><dd data-m-deal>−{{ $fmt((int) $totals['deal_discount_paise']) }}</dd></div>
                        <div data-m-coupon-row @if ((int) $totals['coupon_discount_paise'] <= 0) hidden @endif><dt>Coupon</dt><dd data-m-coupon>−{{ $fmt((int) $totals['coupon_discount_paise']) }}</dd></div>
                        <div>
                            <dt>Delivery Charges</dt>
                            <dd
                                data-m-delivery
                                class="{{ ($delivery['is_free'] ?? false) || (($delivery['is_configured'] ?? false) && (int) ($totals['delivery_paise'] ?? 0) === 0) ? 'text-primary' : '' }}"
                            >
                                @if (($delivery['is_free'] ?? false) || (($delivery['is_configured'] ?? false) && (int) ($totals['delivery_paise'] ?? 0) === 0))
                                    Free
                                @elseif (($delivery['is_configured'] ?? false) && ($delivery['amount_paise'] ?? null) !== null)
                                    {{ $fmt((int) $totals['delivery_paise']) }}
                                @else
                                    {{ $delivery['label'] ?? 'Calculated at checkout' }}
                                @endif
                            </dd>
                        </div>
                    </dl>

                    <div class="min-note" data-m-min-note @if (! $totals['below_minimum']) hidden @endif>
                        @include('webview.partials.icon', ['name' => 'info', 'class' => 'icon-4 icon-fill'])
                        <div>
                            <b>Minimum Order: {{ $fmt((int) $totals['minimum_order_value_paise']) }}</b>
                            <p>Add <span data-m-min-remaining>{{ $fmt((int) $totals['remaining_to_minimum_paise']) }}</span> more to place your farm order.</p>
                        </div>
                    </div>

                    @if ($cashbackHint !== null)
                        <p class="cb-hint">{{ $cashbackHint['message'] ?? '' }}</p>
                    @endif

                    <div class="summary-total">
                        <span>Total Amount</span>
                        <b data-m-total data-testid="cart-total-amount">{{ $fmt((int) $totals['grand_total_paise']) }}</b>
                    </div>

                    <a class="btn btn-primary btn-block" href="{{ mUrl('checkout', $mToken) }}" data-testid="proceed-checkout" data-m-proceed-link @if ($checkoutBlocked) hidden @endif>
                        Proceed to Checkout
                        @include('webview.partials.icon', ['name' => 'arrow-right', 'class' => 'icon-4'])
                    </a>
                    <button type="button" class="btn btn-primary btn-block is-disabled" disabled aria-disabled="true" data-m-proceed-disabled @if (! $checkoutBlocked) hidden @endif>
                        Proceed to Checkout
                    </button>

                    <a class="continue-link" href="{{ mUrl('', $mToken) }}">
                        @include('webview.partials.icon', ['name' => 'arrow-left', 'class' => 'icon-3'])
                        Continue Shopping
                    </a>

                    <div class="summary-trust">
                        <span>@include('webview.partials.icon', ['name' => 'check', 'class' => 'icon-3']) Morning Harvested</span>
                        <span>@include('webview.partials.icon', ['name' => 'check', 'class' => 'icon-3']) Zero Chemical Residue</span>
                    </div>
                </aside>

                <div class="stack">
                    <x-free-gifts-panel
                        :gift-panel="$gifts"
                        :subtotal-paise="(int) ($summary['purchasable_subtotal_paise'] ?? 0)"
                        mode="stateless"
                    />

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
                                        <li data-testid="last-minute-card-{{ $item['slug'] }}">
                                            <span class="lm-photo"><img src="{{ $lmImg }}" alt="{{ $item['name'] }}" loading="lazy"></span>
                                            <h3>{{ $item['name'] }}</h3>
                                            @if (! empty($item['blurb']))
                                                <p class="lm-blurb">{{ $item['blurb'] }}</p>
                                            @endif
                                            <div class="lm-buy">
                                                <div class="lm-price">
                                                    <b>{{ $fmt((int) $item['selling_price_paise']) }}</b>
                                                    <span>/{{ $item['unitLabel'] ?? $item['unit'] }}</span>
                                                </div>
                                                <button type="button" data-m-item-add data-product-id="{{ (int) $item['productId'] }}" data-package-id="{{ $lmPkgId }}" aria-label="Add {{ $item['name'] }} to basket">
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
@endsection
