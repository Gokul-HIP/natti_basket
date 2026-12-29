{{-- Authenticated carts render from Laravel; guests keep the sessionStorage JS basket. --}}
<div>
    @include('storefrontend.partials.header')
    @include('storefrontend.partials.catalogue-bootstrap')

    @if ($authenticatedCart)
        <main id="main" data-testid="cart-main" data-cart-mode="server">
            <div class="wrap page-pad">
                <div class="page-head">
                    <div>
                        <p class="eyebrow eyebrow--primary">Farm-to-kitchen order</p>
                        <h1 class="display-title">My Basket</h1>
                    </div>
                    @if (($cartSummary['total_quantity'] ?? 0) > 0)
                        <span class="count-chip">
                            <x-storefront.icon name="check-circle-2" class="icon-4 icon-fill" />
                            {{ $cartSummary['total_quantity'] }}
                            {{ $cartSummary['total_quantity'] === 1 ? 'item' : 'items' }}
                        </span>
                    @endif
                </div>

                @if ($flashMessage !== '')
                    <div class="status-note" data-testid="cart-flash" data-tone="{{ $flashTone }}">
                        <x-storefront.icon name="info" class="icon-4 icon-fill" />
                        <p>{{ $flashMessage }}</p>
                    </div>
                @endif

                @php
                    $subtotalRupees = ((int) ($cartSummary['purchasable_subtotal_paise'] ?? 0)) / 100;
                    $minRupees = ((int) ($cartSummary['minimum_order_value_paise'] ?? $minOrderPaise ?? 0)) / 100;
                    $remainingRupees = ((int) ($cartSummary['remaining_to_minimum_paise'] ?? 0)) / 100;
                    $deliveryPaise = $cartSummary['delivery_charge_paise'] ?? null;
                    $deliveryConfigured = (bool) ($cartSummary['delivery_is_configured'] ?? false);
                    $deliveryFree = (bool) ($cartSummary['delivery_is_free'] ?? false);
                    $deliveryLabel = (string) ($cartSummary['delivery_label'] ?? 'Pending');
                    $totalPayableRupees = ((int) ($cartSummary['total_payable_paise'] ?? ($cartSummary['purchasable_subtotal_paise'] ?? 0))) / 100;
                    $checkoutBlocked = $checkoutBlocked ?? (($cartSummary['below_minimum'] ?? true) || ($cartSummary['has_unavailable'] ?? false));
                    $giftPanel = $giftPanel ?? ['gifts' => [], 'claims' => [], 'progress_percent' => 0, 'message' => '', 'has_ineligible_claims' => false];
                    $lastMinuteProducts = $lastMinuteProducts ?? [];
                    $basketLines = $cartSummary['basket_lines'] ?? [];
                    $hasCartLines = ($cartSummary['lines'] ?? []) !== [] || $basketLines !== [];
                @endphp

                @if (! $hasCartLines)
                    <section class="empty" data-testid="cart-empty">
                        <span class="empty-icon"><x-storefront.icon name="shopping-bag" class="icon-5" /></span>
                        <h2>Your basket is empty</h2>
                        <p>Looks like you haven't added any farm-fresh produce yet. Explore today's harvest to fill your basket.</p>
                        <a class="btn btn-primary" href="{{ route('storefront.home') }}">Browse Fresh Produce</a>
                    </section>

                    @if ($lastMinuteProducts !== [])
                        <div class="cart-layout" data-testid="cart-empty-lma">
                            <div class="stack">
                                @include('storefrontend.partials.cart-last-minute', ['lastMinuteProducts' => $lastMinuteProducts])
                            </div>
                        </div>
                    @endif
                @else
                    @if ($cartSummary['has_stock_issue'] ?? false)
                        <div class="min-note stock-banner" role="alert" data-testid="cart-stock-banner">
                            <x-storefront.icon name="info" class="icon-4 icon-fill" />
                            <div>
                                <b>Some items are not available in the quantity you chose</b>
                                @foreach ($cartSummary['stock_messages'] as $stockMessage)
                                    <p>{{ $stockMessage }}</p>
                                @endforeach
                                <p><b>{{ \App\Services\CartAvailabilityService::HINT }}.</b></p>
                            </div>
                        </div>
                    @endif

                    <div class="cart-layout">
                        <div class="stack">
                            @foreach ($basketLines as $basketLine)
                                <article
                                    class="cart-line cart-line--weekly-basket"
                                    wire:key="cart-basket-{{ $basketLine['id'] }}"
                                    data-testid="cart-basket-line-{{ $basketLine['id'] }}"
                                >
                                    <div class="cart-line__hit cart-line__hit--static">
                                        <img src="{{ $basketLine['image_url'] }}" alt="" width="96" height="96" loading="lazy">
                                        <span class="cart-line__copy">
                                            <span class="mini-tag">Weekly Basket</span>
                                            <span class="cart-line__name">{{ $basketLine['name'] }}</span>
                                            <span class="cart-line__pack">
                                                {{ count($basketLine['components'] ?? []) }} products
                                                • ₹{{ number_format(((int) $basketLine['unit_price_paise']) / 100, 0) }} / basket
                                            </span>
                                            <ul class="cart-basket-components" data-testid="cart-basket-components-{{ $basketLine['id'] }}">
                                                @foreach ($basketLine['components'] as $component)
                                                    <li>{{ $component['name'] }} · {{ $component['package_label'] }} × {{ $component['quantity'] }}</li>
                                                @endforeach
                                            </ul>
                                        </span>
                                    </div>
                                    <div class="cart-line__controls">
                                        <div class="inline-stepper">
                                            <button
                                                type="button"
                                                aria-label="Decrease {{ $basketLine['name'] }}"
                                                wire:click="decreaseBasket({{ $basketLine['id'] }})"
                                                @disabled($basketLine['quantity'] <= 1)
                                            >
                                                <x-storefront.icon name="minus" class="icon-3" />
                                            </button>
                                            <span>{{ $basketLine['quantity'] }}</span>
                                            <button
                                                type="button"
                                                aria-label="Increase {{ $basketLine['name'] }}"
                                                wire:click="increaseBasket({{ $basketLine['id'] }})"
                                            >
                                                <x-storefront.icon name="plus" class="icon-3" />
                                            </button>
                                        </div>
                                        <b class="cart-line__total" data-testid="cart-basket-total-{{ $basketLine['id'] }}">
                                            ₹{{ number_format(((int) $basketLine['line_total_paise']) / 100, 0) }}
                                        </b>
                                        <button
                                            type="button"
                                            class="icon-btn"
                                            aria-label="Remove {{ $basketLine['name'] }}"
                                            wire:click="removeBasket({{ $basketLine['id'] }})"
                                        >
                                            <x-storefront.icon name="trash-2" class="icon-4" />
                                        </button>
                                    </div>
                                </article>
                            @endforeach

                            @foreach ($cartSummary['lines'] as $line)
                                <article
                                    class="cart-line{{ $line['is_purchasable'] ? '' : ' cart-line--unavailable' }}"
                                    wire:key="cart-item-{{ $line['id'] }}"
                                    data-testid="cart-line-{{ $line['id'] }}"
                                    data-availability="{{ $line['availability_value'] }}"
                                >
                                    <button
                                        type="button"
                                        class="cart-line__hit"
                                        data-cart-sheet-open
                                        data-product-id="{{ (int) ($line['product_id'] ?? 0) }}"
                                        data-package-id="{{ (int) ($line['product_package_id'] ?? 0) }}"
                                        data-name="{{ $line['name'] }}"
                                        data-category="{{ $line['category'] ?? 'Farm Fresh' }}"
                                        data-img="{{ $line['image_url'] ?: '/storefront/assets/images/hero-basket.jpg' }}"
                                        data-price="{{ $line['unit_price_paise'] !== null ? number_format(((int) $line['unit_price_paise']) / 100, 0, '.', '') : '0' }}"
                                        data-testid="cart-line-open-{{ $line['id'] }}"
                                        aria-label="View details for {{ $line['name'] }}"
                                    >
                                        @if ($line['image_url'])
                                            <img src="{{ $line['image_url'] }}" alt="" width="96" height="96" loading="lazy">
                                        @else
                                            <img src="/storefront/assets/images/hero-basket.jpg" alt="" width="96" height="96" loading="lazy">
                                        @endif
                                        <span class="cart-line__copy">
                                            <span class="mini-tag">{{ $line['category'] ?? 'Farm Fresh' }}</span>
                                            <span class="cart-line__name">{{ $line['name'] }}</span>
                                            <span class="cart-line__pack">
                                                {{ $line['package_label'] }}
                                                @if ($line['unit_price_paise'] !== null)
                                                    • ₹{{ number_format(((int) $line['unit_price_paise']) / 100, 0) }}
                                                    / {{ $line['package_label'] }}
                                                    @if (! empty($line['is_deal']) && $line['regular_unit_price_paise'] !== null)
                                                        <s class="muted" data-testid="cart-line-regular-{{ $line['id'] }}">₹{{ number_format(((int) $line['regular_unit_price_paise']) / 100, 0) }}</s>
                                                        <span class="status-pill">Deal of the Day</span>
                                                    @endif
                                                @endif
                                            </span>
                                            @if (! empty($line['availability_message']))
                                                <span class="cart-line__status" data-testid="cart-line-status-{{ $line['id'] }}" data-stock-status="{{ $line['stock_status'] ?? '' }}">
                                                    @unless ($line['is_purchasable'] && $line['availability_value'] === 'available')
                                                        <span class="status-pill">{{ $line['availability_label'] }}</span>
                                                    @endunless
                                                    {{ $line['availability_message'] }}
                                                </span>
                                            @elseif (($line['stock_status'] ?? null) === 'ok' && ! empty($line['stock_label']))
                                                <span class="cart-line__stock" data-testid="cart-line-stock-{{ $line['id'] }}" data-stock-status="ok">{{ $line['stock_label'] }}</span>
                                            @endif
                                        </span>
                                    </button>
                                    <div class="cart-line__controls">
                                        <div class="inline-stepper">
                                            <button
                                                type="button"
                                                aria-label="Decrease {{ $line['name'] }}"
                                                wire:click="decrease({{ $line['id'] }})"
                                                @disabled($line['quantity'] <= 1)
                                            >
                                                <x-storefront.icon name="minus" class="icon-3" />
                                            </button>
                                            <span>{{ $line['quantity'] }}</span>
                                            <button
                                                type="button"
                                                aria-label="Increase {{ $line['name'] }}"
                                                wire:click="increase({{ $line['id'] }})"
                                                @disabled(! $line['can_increase'])
                                            >
                                                <x-storefront.icon name="plus" class="icon-3" />
                                            </button>
                                        </div>
                                        <b class="cart-line__total" data-testid="cart-line-total-{{ $line['id'] }}">
                                            @if ($line['line_total_paise'] !== null)
                                                ₹{{ number_format(((int) $line['line_total_paise']) / 100, 0) }}
                                            @else
                                                —
                                            @endif
                                        </b>
                                        <button
                                            type="button"
                                            class="icon-btn"
                                            aria-label="Remove {{ $line['name'] }}"
                                            wire:click="remove({{ $line['id'] }})"
                                        >
                                            <x-storefront.icon name="trash-2" class="icon-4" />
                                        </button>
                                    </div>
                                </article>
                            @endforeach
                        </div>

                        <aside class="summary-card" data-testid="order-summary">
                            <h2>Order Summary</h2>
                            <dl class="summary-rows">
                                <div>
                                    <dt>Items</dt>
                                    <dd>{{ $cartSummary['total_quantity'] }}</dd>
                                </div>
                                <div>
                                    <dt>Subtotal</dt>
                                    <dd>₹{{ number_format($subtotalRupees, 0) }}</dd>
                                </div>
                                <div>
                                    <dt>Delivery Charges</dt>
                                    <dd
                                        class="{{ $deliveryFree || ($deliveryConfigured && (int) $deliveryPaise === 0) ? 'text-primary' : '' }}"
                                        data-testid="cart-delivery-charge"
                                    >
                                        @if ($deliveryFree || ($deliveryConfigured && (int) $deliveryPaise === 0))
                                            Free
                                        @elseif ($deliveryConfigured && $deliveryPaise !== null)
                                            ₹{{ number_format(((int) $deliveryPaise) / 100, 0) }}
                                        @else
                                            {{ $deliveryLabel }}
                                        @endif
                                    </dd>
                                </div>
                            </dl>

                            @if ($cartSummary['has_unavailable'])
                                <div class="min-note" data-testid="cart-unavailable-note">
                                    <x-storefront.icon name="info" class="icon-4 icon-fill" />
                                    <div>
                                        <b>{{ $cartSummary['unavailable_count'] }} unavailable {{ $cartSummary['unavailable_count'] === 1 ? 'item' : 'items' }}</b>
                                        <p>
                                            {{ ($cartSummary['has_stock_issue'] ?? false)
                                                ? \App\Services\CartAvailabilityService::HINT.'. They are excluded from the subtotal.'
                                                : 'Remove unavailable items before checkout. They are excluded from the subtotal.' }}
                                        </p>
                                    </div>
                                </div>
                            @endif

                            @if ($giftPanel['has_ineligible_claims'] ?? false)
                                <div class="min-note" data-testid="cart-gift-ineligible-note">
                                    <x-storefront.icon name="info" class="icon-4 icon-fill" />
                                    <div>
                                        <b>Gift no longer eligible</b>
                                        <p>Add more eligible products to keep your claimed free gift, or resolve it before checkout.</p>
                                    </div>
                                </div>
                            @endif

                            <x-cashback-hint :hint="$cashbackHint ?? null" />

                            @if ($cartSummary['below_minimum'])
                                <div class="min-note" data-testid="cart-min-note">
                                    <x-storefront.icon name="info" class="icon-4 icon-fill" />
                                    <div>
                                        <b>Minimum Order: ₹{{ number_format($minRupees, 0) }}</b>
                                        <p>Add ₹{{ number_format($remainingRupees, 0) }} more in available items to place your farm order.</p>
                                    </div>
                                </div>
                            @endif

                            <div class="summary-total" data-testid="cart-total-payable">
                                <span>Total Amount</span>
                                <b>₹{{ number_format($totalPayableRupees, 0) }}</b>
                            </div>

                            <a
                                class="btn btn-primary btn-block{{ $checkoutBlocked ? ' is-disabled' : '' }}"
                                href="{{ $checkoutBlocked ? '#' : route('storefront.checkout') }}"
                                @if ($checkoutBlocked) aria-disabled="true" @endif
                                data-testid="cart-checkout"
                            >
                                Proceed to Checkout
                                <x-storefront.icon name="arrow-right" class="icon-4" />
                            </a>
                            <a class="continue-link" href="{{ route('storefront.home') }}">
                                <x-storefront.icon name="arrow-left" class="icon-3" />
                                Continue Shopping
                            </a>
                            <div class="summary-trust">
                                <span><x-storefront.icon name="check" class="icon-3" /> Morning Harvested</span>
                                <span><x-storefront.icon name="check" class="icon-3" /> Zero Chemical Residue</span>
                            </div>
                        </aside>

                        <div class="stack">
                            <section class="gift-panel" data-testid="free-gifts-panel">
                                <div class="gift-head">
                                    <div class="gift-head__copy">
                                        <h2>
                                            <x-storefront.icon name="gift" class="icon-5" />
                                            Free Gifts for You
                                            <span>Spend &amp; Unlock</span>
                                        </h2>
                                        <p class="gift-head__lede">Add fresh native veggies to your basket and unlock authentic farm rewards!</p>
                                    </div>
                                    <p class="gift-msg{{ ($giftPanel['next_threshold_paise'] ?? null) === null && ($giftPanel['gifts'] ?? []) !== [] ? ' is-complete' : '' }}" data-testid="free-gifts-message">
                                        <x-storefront.icon name="check" class="icon-3" />
                                        <span>{{ $giftPanel['message'] ?? '' }}</span>
                                    </p>
                                </div>

                                @if (($giftPanel['gifts'] ?? []) === [])
                                    <p class="muted" data-testid="free-gifts-empty">No free gift milestones are configured yet.</p>
                                @else
                                    @php
                                        $gifts = $giftPanel['gifts'];
                                        $giftCount = count($gifts);
                                        $maxThresholdPaise = max(1, (int) collect($gifts)->max('threshold_paise'));
                                        $panelSubtotalPaise = (int) ($cartSummary['purchasable_subtotal_paise'] ?? 0);
                                        $fillPct = min(100, max(0, ($panelSubtotalPaise / $maxThresholdPaise) * 100));
                                    @endphp
                                    <div class="gift-track" style="--fill: {{ number_format($fillPct, 2, '.', '') }}%" data-testid="free-gifts-track">
                                        <div class="gift-track__rail" aria-hidden="true"></div>
                                        <div class="gift-track__fill" aria-hidden="true"></div>
                                        <span class="gift-track__start" aria-hidden="true"></span>
                                        <div class="gift-node__label is-start" style="--pos: 0%">
                                            <b>₹0</b>
                                        </div>
                                        @foreach ($gifts as $index => $gift)
                                            @php
                                                $done = in_array($gift['state'], ['unlocked', 'claimed', 'ineligible', 'unavailable'], true) && $gift['unlocked'];
                                                $current = ! $done && ($giftPanel['next_threshold_paise'] ?? null) === $gift['threshold_paise'];
                                                $isLast = $index === $giftCount - 1;
                                                $posPct = min(100, max(0, ((int) $gift['threshold_paise'] / $maxThresholdPaise) * 100));
                                                $remainingRupees = max(0, (int) ceil(((int) ($gift['remaining_paise'] ?? 0)) / 100));
                                            @endphp
                                            <span
                                                class="gift-node {{ $done ? 'is-done' : ($current ? 'is-current' : 'is-locked') }}"
                                                style="--pos: {{ number_format($posPct, 2, '.', '') }}%"
                                                aria-hidden="true"
                                            >
                                                @if ($done)
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12" /></svg>
                                                @else
                                                    <x-storefront.icon name="lock" class="icon-3" />
                                                @endif
                                            </span>
                                            <div
                                                class="gift-node__label {{ $isLast ? 'is-end' : '' }}"
                                                style="--pos: {{ number_format($posPct, 2, '.', '') }}%"
                                            >
                                                <b>₹{{ number_format($gift['threshold_rupees'], 0) }}</b>
                                                <span class="gift-node__status {{ $done ? 'is-done' : ($current ? 'is-current' : '') }}">
                                                    @if ($done)
                                                        Unlocked
                                                    @elseif ($current)
                                                        Add ₹{{ number_format($remainingRupees, 0) }} more
                                                    @else
                                                        Locked
                                                    @endif
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>

                                    <div class="gift-grid">
                                        @foreach ($gifts as $gift)
                                            <article
                                                class="gift-card{{ $gift['unlocked'] ? ' is-open' : '' }}"
                                                wire:key="gift-{{ $gift['rule_id'] }}"
                                                data-testid="gift-card-{{ $gift['rule_id'] }}"
                                                data-gift-state="{{ $gift['state'] }}"
                                            >
                                                <div class="gift-card__media">
                                                    <img
                                                        src="{{ $gift['image_url'] }}"
                                                        alt="{{ $gift['name'] }}"
                                                        class="{{ $gift['unlocked'] ? '' : 'is-muted' }}"
                                                    >
                                                    @if (! $gift['unlocked'] && $gift['state'] !== 'unavailable')
                                                        <div class="gift-card__lock-overlay" aria-hidden="true">
                                                            <x-storefront.icon name="lock" class="icon-4" />
                                                            <span>Spend ₹{{ number_format(max(0, (int) ceil(((int) ($gift['remaining_paise'] ?? 0)) / 100)), 0) }} more</span>
                                                        </div>
                                                    @endif
                                                    <span class="gift-card__badge">
                                                        @if ($gift['state'] === 'claimed')
                                                            Claimed
                                                        @elseif ($gift['state'] === 'ineligible')
                                                            Add ₹{{ number_format($gift['remaining_paise'] / 100, 0) }} more to keep
                                                        @elseif ($gift['state'] === 'unlocked')
                                                            Unlocked
                                                        @elseif ($gift['state'] === 'unavailable')
                                                            Gift Unavailable
                                                        @else
                                                            Locked
                                                        @endif
                                                    </span>
                                                </div>
                                                <h3>{{ $gift['name'] }}</h3>
                                                <p class="muted">{{ $gift['description'] }}</p>
                                                <p>
                                                    @if ($gift['mrp_paise'])
                                                        <s class="muted">₹{{ number_format(((int) $gift['mrp_paise']) / 100, 0) }}</s>
                                                    @elseif ($gift['selling_price_paise'])
                                                        <s class="muted">₹{{ number_format(((int) $gift['selling_price_paise']) / 100, 0) }}</s>
                                                    @endif
                                                    <b class="{{ $gift['unlocked'] ? 'text-primary' : '' }}">
                                                        @if (in_array($gift['state'], ['claimed', 'unlocked', 'ineligible'], true))
                                                            FREE (₹0)
                                                        @else
                                                            FREE at ₹{{ number_format($gift['threshold_rupees'], 0) }}
                                                        @endif
                                                    </b>
                                                </p>
                                                @if ($gift['state'] === 'claimed')
                                                    <button type="button" disabled data-testid="gift-claimed-{{ $gift['rule_id'] }}">
                                                        <x-storefront.icon name="check" class="icon-3" />
                                                        Added to Basket
                                                    </button>
                                                @elseif ($gift['state'] === 'ineligible')
                                                    <button type="button" disabled data-testid="gift-ineligible-{{ $gift['rule_id'] }}">
                                                        Restore eligibility
                                                    </button>
                                                @elseif ($gift['can_claim'])
                                                    <button
                                                        type="button"
                                                        wire:click="claimGift({{ $gift['rule_id'] }})"
                                                        data-testid="gift-claim-{{ $gift['rule_id'] }}"
                                                    >
                                                        Claim Gift
                                                        <x-storefront.icon name="plus" class="icon-3" />
                                                    </button>
                                                @else
                                                    <button type="button" disabled>
                                                        Unlock at ₹{{ number_format($gift['threshold_rupees'], 0) }}
                                                    </button>
                                                @endif
                                            </article>
                                        @endforeach
                                    </div>
                                @endif
                            </section>

                            @include('storefrontend.partials.cart-last-minute', ['lastMinuteProducts' => $lastMinuteProducts])
                        </div>
                    </div>
                @endif
            </div>
        </main>

        {{-- SH1: Instant 100% client-side cart product sheet (zero Livewire requests on open/close/pack/qty) --}}
        <div
            id="cart-product-sheet"
            class="dialog cart-product-dialog"
            data-testid="cart-product-sheet"
            wire:ignore
            hidden
        >
            <button type="button" class="dialog__overlay" data-cart-sheet-close aria-label="Close product details"></button>
            <div
                class="dialog__panel dialog__panel--wide cart-product-dialog__panel"
                role="dialog"
                aria-modal="true"
                aria-labelledby="cart-sheet-title"
                tabindex="-1"
            >
                <div class="cart-product-dialog__head" data-cart-sheet-handle>
                    <span class="cart-product-dialog__grab" aria-hidden="true"></span>
                    <span class="eyebrow eyebrow--primary cart-product-dialog__head-cat" data-cs-head-cat>Farm Fresh</span>
                    <button type="button" class="dialog__close cart-product-dialog__close" data-cart-sheet-close aria-label="Close" data-testid="cart-sheet-close">
                        <x-storefront.icon name="x" class="icon-4" />
                    </button>
                </div>

                <div class="cart-product-dialog__scroll" data-cart-sheet-scroll>
                    <div class="cart-product-dialog__grid">
                        <div class="cart-product-dialog__media">
                            <img src="/storefront/assets/images/hero-basket.jpg" alt="" data-cs-img>
                        </div>

                        <div class="cart-product-dialog__body">
                            <p class="eyebrow eyebrow--primary cart-product-dialog__body-cat" data-cs-body-cat>Farm Fresh</p>
                            <h2 class="dialog__title cart-product-dialog__title" id="cart-sheet-title" data-cs-title></h2>

                            <div class="cart-sheet-skeleton" data-cs-skeleton>
                                <div class="cart-sheet-skeleton__line"></div>
                                <div class="cart-sheet-skeleton__line cart-sheet-skeleton__line--short"></div>
                                <div class="cart-sheet-skeleton__pack"></div>
                                <div class="cart-sheet-skeleton__pack"></div>
                            </div>

                            <div class="catalogue-error-note" data-cs-error role="alert" hidden>
                                Couldn't load details. <button type="button" data-cs-retry>Retry</button>
                            </div>

                            <div class="cart-product-dialog__desc-wrap" data-cs-desc-wrap hidden>
                                <p class="dialog__desc cart-product-dialog__desc" data-cs-desc></p>
                                <button type="button" class="cart-product-dialog__more" data-cs-more hidden>Read more</button>
                            </div>

                            <ul class="cart-product-dialog__highlights" data-cs-highlights hidden></ul>

                            <div class="cart-product-dialog__price" data-cs-price-row>
                                <b data-cs-price>₹0</b>
                                <s data-cs-mrp hidden></s>
                                <span class="cart-product-dialog__save" data-cs-save hidden></span>
                            </div>

                            <p class="cart-product-dialog__pack-label" data-cs-pack-label hidden>Choose package</p>
                            <div class="cart-product-dialog__packs" role="listbox" aria-label="Available packages" data-cs-packs hidden></div>
                        </div>
                    </div>
                </div>

                <div class="dialog__footer cart-product-dialog__footer" data-testid="cart-sheet-footer">
                    <div class="inline-stepper cart-product-dialog__stepper">
                        <button type="button" aria-label="Decrease quantity" data-cs-qty-dec disabled>
                            <x-storefront.icon name="minus" class="icon-3" />
                        </button>
                        <span data-cs-qty>1</span>
                        <button type="button" aria-label="Increase quantity" data-cs-qty-inc disabled>
                            <x-storefront.icon name="plus" class="icon-3" />
                        </button>
                    </div>
                    <button
                        type="button"
                        class="btn btn-primary cart-product-dialog__add"
                        data-cs-submit
                        disabled
                    >
                        <span>Add to basket</span>
                        <span class="cart-product-dialog__add-total" data-cs-total>₹0</span>
                    </button>
                </div>
            </div>
        </div>

        @if ($lineDetail)
            @php
                $selectedPack = collect($lineDetail['packs'] ?? [])->firstWhere('id', $lineDetailPackageId)
                    ?? collect($lineDetail['packs'] ?? [])->first();
                $savings = null;
                if ($selectedPack && ! empty($selectedPack['mrp']) && (int) $selectedPack['mrp'] > (int) $selectedPack['price']) {
                    $savings = (int) $selectedPack['mrp'] - (int) $selectedPack['price'];
                }
            @endphp
            @php
                $dialogQty = max(1, (int) ($lineDetailQuantity ?? 1));
                $unitPrice = (float) ($selectedPack['price'] ?? $lineDetail['price'] ?? 0);
                $lineModalTotal = (int) round($unitPrice * $dialogQty);
                $descText = trim((string) ($lineDetail['description'] ?? ''));
                $descLong = mb_strlen($descText) > 130;
            @endphp
            <div class="dialog cart-product-dialog" data-testid="cart-product-dialog" wire:key="cart-product-dialog-{{ $lineDetail['productId'] }}">
                <button type="button" class="dialog__overlay" wire:click="closeLineDetail" aria-label="Close product details"></button>
                <div
                    class="dialog__panel dialog__panel--wide cart-product-dialog__panel"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="cart-product-dialog-title"
                >
                    <div class="cart-product-dialog__head">
                        <span class="cart-product-dialog__grab" aria-hidden="true"></span>
                        <span class="eyebrow eyebrow--primary cart-product-dialog__head-cat">{{ $lineDetail['categoryName'] ?? 'Farm Fresh' }}</span>
                        <button type="button" class="dialog__close cart-product-dialog__close" wire:click="closeLineDetail" aria-label="Close" data-testid="cart-product-dialog-close">
                            <x-storefront.icon name="x" class="icon-4" />
                        </button>
                    </div>

                    <div class="cart-product-dialog__scroll">
                        <div class="cart-product-dialog__grid">
                            <div class="cart-product-dialog__media">
                                <img src="{{ $lineDetail['img'] }}" alt="{{ $lineDetail['name'] }}">
                            </div>

                            <div class="cart-product-dialog__body">
                                <p class="eyebrow eyebrow--primary cart-product-dialog__body-cat">{{ $lineDetail['categoryName'] ?? 'Farm Fresh' }}</p>
                                <h2 class="dialog__title cart-product-dialog__title" id="cart-product-dialog-title" data-testid="cart-product-dialog-name">{{ $lineDetail['name'] }}</h2>
                                @if ($descText !== '')
                                    <div class="cart-product-dialog__desc-wrap" x-data="{ expanded: false }">
                                        <p
                                            class="dialog__desc cart-product-dialog__desc"
                                            :class="{ 'is-expanded': expanded }"
                                            data-testid="cart-product-dialog-description"
                                        >{{ $descText }}</p>
                                        @if ($descLong)
                                            <button
                                                type="button"
                                                class="cart-product-dialog__more"
                                                x-on:click="expanded = !expanded"
                                                x-text="expanded ? 'Show less' : 'Read more'"
                                            >Read more</button>
                                        @endif
                                    </div>
                                @endif

                                @if (! empty($lineDetail['highlights']))
                                    <ul class="cart-product-dialog__highlights" data-testid="cart-product-dialog-highlights">
                                        @foreach ($lineDetail['highlights'] as $highlight)
                                            <li>
                                                <b>{{ $highlight['title'] }}</b>
                                                @if (! empty($highlight['body']))
                                                    <span>{{ $highlight['body'] }}</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif

                                <div class="cart-product-dialog__price" data-testid="cart-product-dialog-price">
                                    <b>₹{{ $selectedPack['price'] ?? $lineDetail['price'] }}</b>
                                    @if (! empty($selectedPack['mrp']))
                                        <s>₹{{ $selectedPack['mrp'] }}</s>
                                    @endif
                                    @if ($savings)
                                        <span class="cart-product-dialog__save">Save ₹{{ $savings }}</span>
                                    @endif
                                </div>

                                <p class="cart-product-dialog__pack-label">Choose package</p>
                                <div class="cart-product-dialog__packs" role="listbox" aria-label="Available packages" data-testid="cart-product-dialog-packs">
                                    @foreach ($lineDetail['packs'] as $pack)
                                        @php
                                            $packId = (int) $pack['id'];
                                            $inStock = (bool) ($pack['inStock'] ?? false);
                                            $isSelected = (int) ($lineDetailPackageId ?? 0) === $packId;
                                        @endphp
                                        <button
                                            type="button"
                                            role="option"
                                            class="cart-pack{{ $isSelected ? ' is-selected' : '' }}{{ $inStock ? '' : ' is-disabled' }}"
                                            wire:click="selectLinePackage({{ $packId }})"
                                            @disabled(! $inStock)
                                            aria-selected="{{ $isSelected ? 'true' : 'false' }}"
                                            data-testid="cart-pack-{{ $packId }}"
                                        >
                                            <span class="cart-pack__main">
                                                <span class="cart-pack__label">{{ $pack['label'] }}</span>
                                                <span class="cart-pack__price">₹{{ $pack['price'] }}</span>
                                                @if (! $inStock)
                                                    <span class="cart-pack__stock">Out of stock</span>
                                                @elseif (($pack['maxUnits'] ?? 0) > 0)
                                                    <span class="cart-pack__stock">Up to {{ $pack['maxUnits'] }} available</span>
                                                @endif
                                            </span>
                                            <span class="cart-pack__tick" aria-hidden="true">✓</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="dialog__footer cart-product-dialog__footer" data-testid="cart-product-dialog-footer">
                        <div class="inline-stepper cart-product-dialog__stepper">
                            <button
                                type="button"
                                aria-label="Decrease quantity"
                                wire:click="decrementLineDetailQty"
                                @disabled($dialogQty <= 1)
                            >
                                <x-storefront.icon name="minus" class="icon-3" />
                            </button>
                            <span data-testid="cart-product-dialog-qty">{{ $dialogQty }}</span>
                            <button
                                type="button"
                                aria-label="Increase quantity"
                                wire:click="incrementLineDetailQty"
                                @disabled(! ($selectedPack['inStock'] ?? false) || ((int) ($selectedPack['maxUnits'] ?? 0) > 0 && $dialogQty >= (int) $selectedPack['maxUnits']))
                            >
                                <x-storefront.icon name="plus" class="icon-3" />
                            </button>
                        </div>
                        <button
                            type="button"
                            class="btn btn-primary cart-product-dialog__add"
                            wire:click="addLinePackage"
                            @disabled(! ($selectedPack['inStock'] ?? false))
                            data-testid="cart-product-dialog-add"
                        >
                            <span>Add to basket</span>
                            <span class="cart-product-dialog__add-total">₹{{ number_format($lineModalTotal, 0) }}</span>
                        </button>
                    </div>
                </div>
            </div>
        @endif
    @else
        <main id="main" wire:ignore data-testid="cart-main" data-cart-mode="guest"></main>
    @endif

    @include('storefrontend.partials.footer')
</div>

@script
<script>
    let attachSheetDragFn = null;
    import(window.__ASSET_V?.['sheet-drag'] || '/storefront/js/sheet-drag.js').then((mod) => {
        attachSheetDragFn = mod.attachSheetDrag;
    }).catch(() => {});

    const adjustGiftLabelOverlaps = () => {
        document.querySelectorAll('.gift-track').forEach((track) => {
            const labels = Array.from(track.querySelectorAll('.gift-node__label:not(.is-start)'));
            labels.forEach((el) => el.classList.remove('is-shifted-left'));
            if (labels.length < 2) return;
            const trackRect = track.getBoundingClientRect();
            const centers = labels.map((el) => {
                const pos = parseFloat(el.style.getPropertyValue('--pos')) || 0;
                return trackRect.left + (trackRect.width * pos) / 100;
            });
            for (let i = 0; i < labels.length - 1; i++) {
                if (centers[i + 1] - centers[i] < 90) {
                    labels[i].classList.add('is-shifted-left');
                }
            }
        });
    };

    /*
     * Manual QA checklist (SH2):
     * 1. Open A -> drag top bar down to dismiss -> tap uncached B (1st tap must open immediately).
     * 2. Drag-close B -> tap cached A (instant) -> tap uncached C (1st tap must open immediately).
     * 3. Close via X, backdrop, Escape, and Add to basket -> next uncached row opens on 1st tap.
     * 4. Tap B quickly while A is still closing -> A close timer cancels, B opens cleanly.
     * 5. Offline/error on line-detail fetch -> inline "Couldn't load details. Retry" works.
     */
    // SH1/SH2: Explicit state machine for instant client-side cart product sheet
    // States: 'closed' | 'opening' | 'open' | 'closing'
    const detailCache = new Map();
    const sheet = document.getElementById('cart-product-sheet');
    const panel = sheet?.querySelector('.cart-product-dialog__panel');
    const backdrop = sheet?.querySelector('.dialog__overlay');
    const handle = sheet?.querySelector('[data-cart-sheet-handle]');
    const scrollEl = sheet?.querySelector('[data-cart-sheet-scroll]');
    const closeBtn = sheet?.querySelector('[data-testid="cart-sheet-close"]');

    let sheetState = 'closed';
    let currentId = null;
    let latestToken = 0;
    let fetchController = null;
    let closeTimer = 0;
    let touchUnlockTimer = 0;
    let ghostClickCleanup = null;
    let openedAt = 0;
    let lastOpener = null;
    let dragCtrl = null;
    let csState = { productId: 0, packageId: 0, packs: [], qty: 1 };

    // Opt-in debug logger: ?sheetdebug=1 (console) or ?sheetdebug=screen (on-screen panel for phones)
    const sheetDebugMode = (() => {
        try {
            const p = new URLSearchParams(window.location.search).get('sheetdebug');
            if (p === 'screen') return 'screen';
            if (p === '1') return 'console';
            if (window.localStorage?.getItem('sheetdebug') === 'screen') return 'screen';
            if (window.localStorage?.getItem('sheetdebug') === '1') return 'console';
            return '';
        } catch {
            return '';
        }
    })();
    const isSheetDebug = () => sheetDebugMode !== '';
    const debugLines = [];
    let debugBodyEl = null;

    if (sheetDebugMode === 'screen') {
        const dbg = document.createElement('div');
        dbg.id = 'sheet-debug-panel';
        dbg.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:99999;max-height:35vh;display:flex;flex-direction:column;background:rgba(15,23,18,.94);color:#d1fae5;font:11px/1.35 ui-monospace,SFMono-Regular,Menlo,monospace;pointer-events:none;border-top:1px solid #10b981;';
        dbg.innerHTML = '<div style="display:flex;gap:6px;padding:4px 8px;border-bottom:1px solid rgba(255,255,255,.15);pointer-events:auto;"><b style="margin-right:auto;">sheetdebug</b><button type="button" data-dbg-copy style="background:#065f46;color:#fff;border:0;border-radius:4px;padding:2px 8px;font:inherit;">Copy</button><button type="button" data-dbg-clear style="background:#374151;color:#fff;border:0;border-radius:4px;padding:2px 8px;font:inherit;">Clear</button><button type="button" data-dbg-hide style="background:#7f1d1d;color:#fff;border:0;border-radius:4px;padding:2px 8px;font:inherit;">Hide</button></div><div data-dbg-body style="overflow-y:auto;padding:4px 8px;pointer-events:auto;white-space:pre-wrap;word-break:break-word;"></div>';
        document.body.appendChild(dbg);
        debugBodyEl = dbg.querySelector('[data-dbg-body]');
        dbg.querySelector('[data-dbg-clear]')?.addEventListener('click', () => {
            debugLines.length = 0;
            if (debugBodyEl) debugBodyEl.textContent = '';
        });
        dbg.querySelector('[data-dbg-hide]')?.addEventListener('click', () => {
            dbg.remove();
            debugBodyEl = null;
        });
        dbg.querySelector('[data-dbg-copy]')?.addEventListener('click', () => {
            const text = debugLines.join('\n');
            if (navigator.clipboard?.writeText) {
                navigator.clipboard.writeText(text).catch(() => {});
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                ta.remove();
            }
        });
    }

    const slog = (label, data = {}) => {
        if (!isSheetDebug()) return;
        const line = `[${performance.now().toFixed(0)}ms] ${label} ${JSON.stringify(data)}`;
        if (sheetDebugMode === 'screen' && debugBodyEl) {
            debugLines.push(line);
            if (debugLines.length > 200) debugLines.shift();
            debugBodyEl.textContent = debugLines.join('\n');
            debugBodyEl.scrollTop = debugBodyEl.scrollHeight;
        }
        console.groupCollapsed(`[sheetdebug ${performance.now().toFixed(1)}ms] ${label}`);
        console.log(data);
        console.groupEnd();
    };
    const setSheetState = (next, reason) => {
        if (sheetState === next) return;
        slog('state', { from: sheetState, to: next, reason, currentId });
        sheetState = next;
    };

    const setScrollLock = (locked) => {
        document.documentElement.classList.toggle('modal-open', locked);
        document.body.classList.toggle('modal-open', locked);
    };

    if (isSheetDebug()) {
        ['pointerdown', 'pointerup', 'pointercancel', 'click'].forEach((type) => {
            document.addEventListener(type, (ev) => {
                const top = typeof ev.clientX === 'number' && typeof ev.clientY === 'number'
                    ? document.elementFromPoint(ev.clientX, ev.clientY)
                    : null;
                const desc = (el) => (el ? `${el.tagName}#${el.id}.${String(el.className || '').trim()}` : 'null');
                slog(`capture:${type}`, {
                    pt: ev.pointerType || '',
                    target: desc(ev.target),
                    elementFromPoint: desc(top),
                    insideSheet: Boolean(top && sheet?.contains(top)),
                    sheetState,
                    sheetHidden: Boolean(sheet?.hidden),
                    sheetInert: Boolean(sheet?.inert),
                });
            }, { capture: true, passive: true });
        });
    }

    const esc = (s) => String(s ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');
    const reducedMotion = () => Boolean(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

    const setSheetText = (sel, val) => {
        const el = sheet?.querySelector(sel);
        if (el) el.textContent = val;
    };

    const selectedPack = () => csState.packs.find((p) => Number(p.id) === Number(csState.packageId)) || csState.packs.find((p) => p.inStock) || csState.packs[0] || null;

    const clearInlineSheetStyles = () => {
        if (panel) {
            panel.style.transform = '';
            panel.style.opacity = '';
            panel.style.transition = '';
            panel.style.willChange = '';
            panel.style.pointerEvents = '';
            panel.classList.remove('is-dragging');
        }
        if (backdrop) {
            backdrop.style.opacity = '';
            backdrop.style.transition = '';
            backdrop.style.pointerEvents = '';
        }
        handle?.classList.remove('is-grabbing');
    };

    const renderSheetFooterAndPrice = () => {
        if (!sheet) return;
        const pack = selectedPack();
        const priceEl = sheet.querySelector('[data-cs-price]');
        const mrpEl = sheet.querySelector('[data-cs-mrp]');
        const saveEl = sheet.querySelector('[data-cs-save]');
        const qtyEl = sheet.querySelector('[data-cs-qty]');
        const decBtn = sheet.querySelector('[data-cs-qty-dec]');
        const incBtn = sheet.querySelector('[data-cs-qty-inc]');
        const submitBtn = sheet.querySelector('[data-cs-submit]');
        const totalEl = sheet.querySelector('[data-cs-total]');

        const unit = Number(pack?.price ?? 0);
        const mrp = pack?.mrp ? Number(pack.mrp) : 0;
        const max = Number(pack?.maxUnits ?? 0);
        const inStock = Boolean(pack?.inStock);

        if (priceEl) priceEl.textContent = `₹${unit}`;
        if (mrpEl) {
            mrpEl.textContent = mrp > unit ? `₹${mrp}` : '';
            mrpEl.hidden = !(mrp > unit);
        }
        if (saveEl) {
            const diff = mrp > unit ? Math.round(mrp - unit) : 0;
            saveEl.textContent = diff > 0 ? `Save ₹${diff}` : '';
            saveEl.hidden = diff <= 0;
        }
        if (qtyEl) qtyEl.textContent = String(csState.qty);
        if (decBtn) decBtn.disabled = csState.qty <= 1;
        if (incBtn) incBtn.disabled = !inStock || (max > 0 && csState.qty >= max);
        if (submitBtn) submitBtn.disabled = !pack || !inStock;
        if (totalEl) totalEl.textContent = `₹${Math.round(unit * csState.qty)}`;
    };

    const renderSheetPacks = () => {
        const packsWrap = sheet?.querySelector('[data-cs-packs]');
        const packLabel = sheet?.querySelector('[data-cs-pack-label]');
        if (!packsWrap) return;
        if (!csState.packs.length) {
            packsWrap.hidden = true;
            if (packLabel) packLabel.hidden = true;
            return;
        }
        if (packLabel) packLabel.hidden = false;
        packsWrap.hidden = false;
        packsWrap.innerHTML = csState.packs.map((p) => {
            const isSel = Number(p.id) === Number(csState.packageId);
            const stock = !p.inStock
                ? 'Out of stock'
                : (Number(p.maxUnits || 0) > 0 ? `Up to ${p.maxUnits} available` : '');
            return `<button type="button" role="option" class="cart-pack${isSel ? ' is-selected' : ''}${p.inStock ? '' : ' is-disabled'}" data-cs-pack-id="${p.id}" aria-selected="${isSel ? 'true' : 'false'}"${p.inStock ? '' : ' disabled'}><span class="cart-pack__main"><span class="cart-pack__label">${esc(p.label)}</span><span class="cart-pack__price">₹${esc(p.price)}</span>${stock ? `<span class="cart-pack__stock">${esc(stock)}</span>` : ''}</span><span class="cart-pack__tick" aria-hidden="true">✓</span></button>`;
        }).join('');
    };

    const applyDetailPayload = (data, preferredPackageId) => {
        if (!sheet || Number(data.productId) !== Number(currentId)) return;
        const skel = sheet.querySelector('[data-cs-skeleton]');
        const errEl = sheet.querySelector('[data-cs-error]');
        if (skel) skel.hidden = true;
        if (errEl) errEl.hidden = true;

        setSheetText('[data-cs-head-cat]', data.categoryName || 'Farm Fresh');
        setSheetText('[data-cs-body-cat]', data.categoryName || 'Farm Fresh');
        setSheetText('[data-cs-title]', data.name || '');
        const imgEl = sheet.querySelector('[data-cs-img]');
        if (imgEl && data.img) {
            imgEl.src = data.img;
            imgEl.alt = data.name || '';
        }

        const descWrap = sheet.querySelector('[data-cs-desc-wrap]');
        const descEl = sheet.querySelector('[data-cs-desc]');
        const moreBtn = sheet.querySelector('[data-cs-more]');
        const descText = String(data.description || '').trim();
        if (descWrap && descEl) {
            descEl.textContent = descText;
            descEl.classList.remove('is-expanded');
            descWrap.hidden = descText === '';
            if (moreBtn) {
                moreBtn.textContent = 'Read more';
                moreBtn.hidden = descText.length <= 130;
            }
        }

        const hlEl = sheet.querySelector('[data-cs-highlights]');
        const highlights = Array.isArray(data.highlights) ? data.highlights : [];
        if (hlEl) {
            hlEl.hidden = highlights.length === 0;
            hlEl.innerHTML = highlights.map((h) => `<li><b>${esc(h.title)}</b>${h.body ? `<span>${esc(h.body)}</span>` : ''}</li>`).join('');
        }

        csState.packs = Array.isArray(data.packs) ? data.packs : [];
        const preferred = csState.packs.find((p) => Number(p.id) === Number(preferredPackageId) && p.inStock);
        const fallback = csState.packs.find((p) => p.inStock) || csState.packs[0];
        csState.packageId = Number((preferred || fallback)?.id || 0);
        csState.qty = 1;
        renderSheetPacks();
        renderSheetFooterAndPrice();
    };

    const isKeyboardInput = () => document.documentElement.dataset.input === 'keyboard';

    const finishClose = ({ returnFocus = true, caller = 'unknown' } = {}) => {
        const kb = isKeyboardInput();
        slog('finishClose', { caller, sheetState, currentId, returnFocus, dataInput: document.documentElement.dataset.input || 'pointer' });
        if (closeTimer) {
            window.clearTimeout(closeTimer);
            closeTimer = 0;
        }
        if (touchUnlockTimer) {
            window.clearTimeout(touchUnlockTimer);
            touchUnlockTimer = 0;
        }
        if (ghostClickCleanup) {
            ghostClickCleanup();
            ghostClickCleanup = null;
        }
        if (fetchController) {
            fetchController.abort();
            fetchController = null;
        }
        latestToken += 1;
        if (dragCtrl) {
            dragCtrl.reset?.();
            dragCtrl.destroy?.();
            dragCtrl = null;
        }
        clearInlineSheetStyles();
        if (sheet && document.activeElement && sheet.contains(document.activeElement)) {
            document.activeElement.blur?.();
        }
        if (sheet) {
            sheet.classList.remove('is-closing');
            sheet.style.pointerEvents = 'none';
            sheet.setAttribute('inert', '');
            sheet.hidden = true;
        }
        setScrollLock(false);
        currentId = null;
        setSheetState('closed', `finishClose:${caller}`);
        const openerToFocus = lastOpener;
        lastOpener = null;
        if (returnFocus && kb) openerToFocus?.focus?.();
    };

    const closeCartSheet = ({ immediate = false, returnFocus = true, caller = 'close' } = {}) => {
        if (!sheet) {
            finishClose({ returnFocus: false, caller: `${caller}:no-sheet` });
            return;
        }
        if (sheetState === 'closed' && sheet.hidden) return;
        // Immediately prevent the closing sheet from intercepting any subsequent tap
        sheet.style.pointerEvents = 'none';
        sheet.setAttribute('inert', '');
        if (immediate || reducedMotion()) {
            finishClose({ returnFocus, caller });
            return;
        }
        if (sheetState === 'closing') return;
        setSheetState('closing', caller);
        if (dragCtrl) {
            dragCtrl.reset?.();
            dragCtrl.destroy?.();
            dragCtrl = null;
        }
        sheet.classList.add('is-closing');
        if (closeTimer) window.clearTimeout(closeTimer);
        closeTimer = window.setTimeout(() => {
            closeTimer = 0;
            finishClose({ returnFocus, caller: `${caller}:timeout` });
        }, 260);
    };

    const safeApplyDetailPayload = (data, preferredPackageId) => {
        try {
            applyDetailPayload(data, preferredPackageId);
        } catch (err) {
            slog('render:error', { error: String(err) });
            const skel = sheet?.querySelector('[data-cs-skeleton]');
            const errEl = sheet?.querySelector('[data-cs-error]');
            if (skel) skel.hidden = true;
            if (errEl) errEl.hidden = false;
        }
    };

    const loadProductDetail = (productId, preferredPackageId, token) => {
        const skel = sheet?.querySelector('[data-cs-skeleton]');
        const errEl = sheet?.querySelector('[data-cs-error]');
        if (errEl) errEl.hidden = true;

        if (detailCache.has(productId)) {
            slog('fetch:cache-hit', { productId, token });
            safeApplyDetailPayload(detailCache.get(productId), preferredPackageId);
            return;
        }

        if (skel) skel.hidden = false;
        if (fetchController) fetchController.abort();
        fetchController = typeof AbortController === 'function' ? new AbortController() : null;
        slog('fetch:start', { productId, token });

        fetch(`/api/storefront/products/${productId}/line-detail`, {
            headers: { Accept: 'application/json' },
            signal: fetchController ? fetchController.signal : undefined,
        })
            .then((res) => (res.ok ? res.json() : Promise.reject(new Error('load-failed'))))
            .then((data) => {
                if (!data) return Promise.reject(new Error('empty'));
                detailCache.set(productId, data);
                if (token !== latestToken || (sheetState !== 'opening' && sheetState !== 'open') || currentId !== productId) {
                    slog('fetch:ignored', { productId, token, latestToken, sheetState, currentId });
                    return;
                }
                slog('fetch:apply', { productId, token });
                safeApplyDetailPayload(data, preferredPackageId);
            })
            .catch((err) => {
                if (err && err.name === 'AbortError') {
                    slog('fetch:aborted', { productId, token });
                    return;
                }
                if (token !== latestToken || (sheetState !== 'opening' && sheetState !== 'open') || currentId !== productId) {
                    slog('fetch:error-ignored', { productId, token, sheetState, currentId });
                    return;
                }
                slog('fetch:error', { productId, token, error: String(err) });
                if (skel) skel.hidden = true;
                if (errEl) errEl.hidden = false;
            });
    };

    const prefetchMissingLineDetails = () => {
        const ids = [...new Set(
            [...document.querySelectorAll('[data-cart-sheet-open]')]
                .map((el) => Number(el.dataset.productId || 0))
                .filter((id) => id > 0 && !detailCache.has(id)),
        )].slice(0, 24);
        if (!ids.length) return;
        slog('prefetch:batch', { ids });
        fetch(`/api/storefront/products/line-details?ids=${ids.join(',')}`, { headers: { Accept: 'application/json' } })
            .then((res) => (res.ok ? res.json() : null))
            .then((json) => {
                const map = json?.data || {};
                Object.values(map).forEach((item) => {
                    if (item && Number(item.productId) > 0) {
                        detailCache.set(Number(item.productId), item);
                    }
                });
                slog('prefetch:done', { count: Object.keys(map).length });
            })
            .catch(() => {});
    };

    const schedulePrefetch = () => {
        if (typeof window.requestIdleCallback === 'function') {
            window.requestIdleCallback(prefetchMissingLineDetails, { timeout: 1000 });
        } else {
            window.setTimeout(prefetchMissingLineDetails, 300);
        }
    };

    const openCartSheet = (trigger, { fromTouch = false } = {}) => {
        if (!sheet || !panel) return;
        const productId = Number(trigger.dataset.productId || 0);
        if (productId < 1) {
            finishClose({ returnFocus: false, caller: 'open:invalid-id' });
            return;
        }
        const preferredPackageId = Number(trigger.dataset.packageId || 0);
        slog('openCartSheet', { productId, cacheHit: detailCache.has(productId), prevState: sheetState, fromTouch });

        // Cancel any in-flight close animation/timer or stale fetch before opening
        if (sheetState === 'closing') {
            finishClose({ returnFocus: false, caller: 'open:cancel-closing' });
        }
        if (closeTimer) {
            window.clearTimeout(closeTimer);
            closeTimer = 0;
        }
        if (touchUnlockTimer) {
            window.clearTimeout(touchUnlockTimer);
            touchUnlockTimer = 0;
        }
        if (fetchController) {
            fetchController.abort();
            fetchController = null;
        }
        if (dragCtrl) {
            dragCtrl.reset?.();
            dragCtrl.destroy?.();
            dragCtrl = null;
        }
        clearInlineSheetStyles();

        const token = ++latestToken;
        openedAt = performance.now();
        setSheetState('opening', `open:${productId}`);
        currentId = productId;
        lastOpener = trigger;
        csState = { productId, packageId: preferredPackageId, packs: [], qty: 1 };

        setSheetText('[data-cs-head-cat]', trigger.dataset.category || 'Farm Fresh');
        setSheetText('[data-cs-body-cat]', trigger.dataset.category || 'Farm Fresh');
        setSheetText('[data-cs-title]', trigger.dataset.name || '');
        setSheetText('[data-cs-price]', `₹${trigger.dataset.price || 0}`);
        setSheetText('[data-cs-total]', `₹${trigger.dataset.price || 0}`);
        const imgEl = sheet.querySelector('[data-cs-img]');
        if (imgEl && trigger.dataset.img) {
            imgEl.src = trigger.dataset.img;
            imgEl.alt = trigger.dataset.name || '';
        }

        const skel = sheet.querySelector('[data-cs-skeleton]');
        const errEl = sheet.querySelector('[data-cs-error]');
        const descWrap = sheet.querySelector('[data-cs-desc-wrap]');
        const hlEl = sheet.querySelector('[data-cs-highlights]');
        const packsWrap = sheet.querySelector('[data-cs-packs]');
        const packLabel = sheet.querySelector('[data-cs-pack-label]');
        if (skel) skel.hidden = false;
        if (errEl) errEl.hidden = true;
        if (descWrap) descWrap.hidden = true;
        if (hlEl) hlEl.hidden = true;
        if (packsWrap) packsWrap.hidden = true;
        if (packLabel) packLabel.hidden = true;
        if (scrollEl) scrollEl.scrollTop = 0;

        sheet.style.pointerEvents = '';
        sheet.removeAttribute('inert');
        sheet.classList.remove('is-closing');
        sheet.hidden = false;
        setScrollLock(true);

        // SH6: Keep backdrop/panel non-interactive briefly after a touch open so ghost clicks cannot hit them
        if (fromTouch) {
            if (backdrop) backdrop.style.pointerEvents = 'none';
            if (panel) panel.style.pointerEvents = 'none';
            touchUnlockTimer = window.setTimeout(() => {
                touchUnlockTimer = 0;
                if (backdrop) backdrop.style.pointerEvents = '';
                if (panel) panel.style.pointerEvents = '';
            }, 350);
        }

        if (attachSheetDragFn) {
            dragCtrl = attachSheetDragFn({
                sheet,
                panel,
                backdrop,
                handle,
                scrollEl,
                onClose: () => {
                    slog('drag:dismiss', { currentId });
                    finishClose({ returnFocus: true, caller: 'drag-dismiss' });
                },
            });
        }

        if (isKeyboardInput()) {
            closeBtn?.focus?.();
        } else {
            panel?.focus?.({ preventScroll: true });
        }
        slog('openCartSheet:focused', { dataInput: document.documentElement.dataset.input || 'pointer' });
        setSheetState('open', `open:${productId}`);

        loadProductDetail(productId, preferredPackageId, token);
    };

    // SH5/SH6: Tap-based row activation for touch/pen with one-shot ghost-click interceptor
    const TAP_MOVE_MAX_PX = 10;
    const TAP_DURATION_MAX_MS = 600;
    const TAP_CLICK_DEDUPE_MS = 500;
    const GHOST_CLICK_WINDOW_MS = 600;
    const GHOST_CLICK_RADIUS_PX = 24;
    const OPEN_CLOSE_GUARD_MS = 400;
    let tapStart = null;
    let lastTouchOpenAt = 0;

    const installGhostClickInterceptor = (x, y) => {
        if (ghostClickCleanup) {
            ghostClickCleanup();
            ghostClickCleanup = null;
        }
        const installedAt = performance.now();
        let timer = 0;
        const onGhostClick = (ev) => {
            const elapsed = performance.now() - installedAt;
            const dist = Math.hypot((ev.clientX || 0) - x, (ev.clientY || 0) - y);
            if (elapsed <= GHOST_CLICK_WINDOW_MS && dist <= GHOST_CLICK_RADIUS_PX) {
                ev.preventDefault();
                ev.stopImmediatePropagation();
                slog('ghost-click swallowed', { elapsed: Math.round(elapsed), dist: Math.round(dist) });
            }
            cleanup();
        };
        const cleanup = () => {
            if (timer) {
                window.clearTimeout(timer);
                timer = 0;
            }
            document.removeEventListener('click', onGhostClick, true);
            if (ghostClickCleanup === cleanup) ghostClickCleanup = null;
        };
        document.addEventListener('click', onGhostClick, true);
        timer = window.setTimeout(cleanup, GHOST_CLICK_WINDOW_MS);
        ghostClickCleanup = cleanup;
    };

    document.addEventListener('pointerdown', (event) => {
        if (event.pointerType === 'mouse') return;
        if (event.target.closest?.('.cart-line__controls, .inline-stepper, .icon-btn')) return;
        const opener = event.target.closest?.('[data-cart-sheet-open]');
        if (!opener) return;
        tapStart = { x: event.clientX, y: event.clientY, time: performance.now(), opener };
        const pid = Number(opener.dataset.productId || 0);
        if (pid > 0 && !detailCache.has(pid)) {
            fetch(`/api/storefront/products/${pid}/line-detail`, { headers: { Accept: 'application/json' } })
                .then((res) => (res.ok ? res.json() : null))
                .then((data) => {
                    if (data && Number(data.productId) > 0) detailCache.set(Number(data.productId), data);
                })
                .catch(() => {});
        }
    }, { passive: true });

    document.addEventListener('pointerup', (event) => {
        if (!tapStart) return;
        const s = tapStart;
        tapStart = null;
        if (event.pointerType === 'mouse') return;
        if (event.target.closest?.('.cart-line__controls, .inline-stepper, .icon-btn')) return;
        const dist = Math.hypot(event.clientX - s.x, event.clientY - s.y);
        const dur = performance.now() - s.time;
        if (dist < TAP_MOVE_MAX_PX && dur < TAP_DURATION_MAX_MS && s.opener.isConnected) {
            lastTouchOpenAt = performance.now();
            slog('tap:open', { dist: Math.round(dist), dur: Math.round(dur), productId: s.opener.dataset.productId });
            installGhostClickInterceptor(event.clientX, event.clientY);
            openCartSheet(s.opener, { fromTouch: true });
        }
    }, { passive: true });

    document.addEventListener('pointercancel', () => {
        tapStart = null;
    }, { passive: true });

    window.addEventListener('pagehide', () => finishClose({ returnFocus: false, caller: 'pagehide' }));

    document.addEventListener('click', (event) => {
        // Ignore clicks on stepper/trash/links inside cart rows
        if (event.target.closest('.cart-line__controls, .inline-stepper, .icon-btn')) {
            return;
        }
        const opener = event.target.closest('[data-cart-sheet-open]');
        if (opener) {
            event.preventDefault();
            if (performance.now() - lastTouchOpenAt < TAP_CLICK_DEDUPE_MS) {
                return;
            }
            openCartSheet(opener, { fromTouch: false });
            return;
        }
        if (event.target.closest('[data-cart-sheet-close]')) {
            event.preventDefault();
            if (performance.now() - openedAt < OPEN_CLOSE_GUARD_MS) {
                slog('ignored backdrop click (within 400ms of open)', { elapsed: Math.round(performance.now() - openedAt) });
                return;
            }
            closeCartSheet();
            return;
        }
        if (!sheet || sheet.hidden) return;
        if (event.target.closest('[data-cs-retry]') && currentId) {
            event.preventDefault();
            loadProductDetail(currentId, csState.packageId, ++latestToken);
            return;
        }
        const packBtn = event.target.closest('[data-cs-pack-id]');
        if (packBtn && !packBtn.disabled) {
            csState.packageId = Number(packBtn.dataset.csPackId || 0);
            csState.qty = 1;
            renderSheetPacks();
            renderSheetFooterAndPrice();
            return;
        }
        if (event.target.closest('[data-cs-more]')) {
            const descEl = sheet.querySelector('[data-cs-desc]');
            const moreBtn = sheet.querySelector('[data-cs-more]');
            if (descEl && moreBtn) {
                const expanded = descEl.classList.toggle('is-expanded');
                moreBtn.textContent = expanded ? 'Show less' : 'Read more';
            }
            return;
        }
        if (event.target.closest('[data-cs-qty-dec]')) {
            if (csState.qty > 1) {
                csState.qty -= 1;
                renderSheetFooterAndPrice();
            }
            return;
        }
        if (event.target.closest('[data-cs-qty-inc]')) {
            const pack = selectedPack();
            const max = Number(pack?.maxUnits ?? 0);
            if (pack?.inStock && (max === 0 || csState.qty < max)) {
                csState.qty += 1;
                renderSheetFooterAndPrice();
            }
            return;
        }
        if (event.target.closest('[data-cs-submit]')) {
            const pack = selectedPack();
            if (!pack || !pack.inStock) return;
            const pid = csState.productId;
            const pkid = Number(pack.id);
            const qty = csState.qty;
            closeCartSheet();
            $wire.addProductPackage(pid, pkid, qty);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (!sheet || sheet.hidden) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeCartSheet();
            return;
        }
        if (event.key === 'Tab' && panel) {
            const focusable = [...panel.querySelectorAll('button:not([disabled]), [href], input:not([disabled]), [tabindex]:not([tabindex="-1"])')]
                .filter((el) => el.offsetParent !== null);
            if (!focusable.length) return;
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && (document.activeElement === first || !panel.contains(document.activeElement))) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !panel.contains(document.activeElement))) {
                event.preventDefault();
                first.focus();
            }
        }
    });

    const syncCartDialogScrollLock = () => {
        const hasVisibleServerDialog = Boolean(document.querySelector('.cart-product-dialog:not([hidden])'));
        document.body.style.overflow = hasVisibleServerDialog ? 'hidden' : '';
    };
    requestAnimationFrame(() => {
        adjustGiftLabelOverlaps();
        syncCartDialogScrollLock();
        schedulePrefetch();
    });
    window.addEventListener('resize', adjustGiftLabelOverlaps);
    if (window.Livewire) {
        window.Livewire.hook('morph.updated', () => requestAnimationFrame(() => {
            adjustGiftLabelOverlaps();
            syncCartDialogScrollLock();
            schedulePrefetch();
        }));
    }
</script>
@endscript
