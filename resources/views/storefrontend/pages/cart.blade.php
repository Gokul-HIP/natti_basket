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
                                        wire:click="openLineDetail({{ $line['id'] }})"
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

        @if ($lineDetail)
            @php
                $selectedPack = collect($lineDetail['packs'] ?? [])->firstWhere('id', $lineDetailPackageId)
                    ?? collect($lineDetail['packs'] ?? [])->first();
                $savings = null;
                if ($selectedPack && ! empty($selectedPack['mrp']) && (int) $selectedPack['mrp'] > (int) $selectedPack['price']) {
                    $savings = (int) $selectedPack['mrp'] - (int) $selectedPack['price'];
                }
            @endphp
            <div class="dialog cart-product-dialog" data-testid="cart-product-dialog" wire:key="cart-product-dialog-{{ $lineDetail['productId'] }}">
                <button type="button" class="dialog__overlay" wire:click="closeLineDetail" aria-label="Close product details"></button>
                <div
                    class="dialog__panel dialog__panel--wide cart-product-dialog__panel"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="cart-product-dialog-title"
                >
                    <button type="button" class="dialog__close" wire:click="closeLineDetail" aria-label="Close" data-testid="cart-product-dialog-close">
                        <x-storefront.icon name="x" class="icon-4" />
                    </button>

                    <div class="cart-product-dialog__media">
                        <img src="{{ $lineDetail['img'] }}" alt="{{ $lineDetail['name'] }}">
                    </div>

                    <div class="cart-product-dialog__body">
                        <p class="eyebrow eyebrow--primary">{{ $lineDetail['categoryName'] ?? 'Farm Fresh' }}</p>
                        <h2 class="dialog__title" id="cart-product-dialog-title" data-testid="cart-product-dialog-name">{{ $lineDetail['name'] }}</h2>
                        @if (! empty($lineDetail['description']))
                            <p class="dialog__desc" data-testid="cart-product-dialog-description">{{ $lineDetail['description'] }}</p>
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
                                    <span class="cart-pack__label">{{ $pack['label'] }}</span>
                                    <span class="cart-pack__price">₹{{ $pack['price'] }}</span>
                                    @if (! $inStock)
                                        <span class="cart-pack__stock">Out of stock</span>
                                    @elseif (($pack['maxUnits'] ?? 0) > 0)
                                        <span class="cart-pack__stock">Up to {{ $pack['maxUnits'] }} available</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>

                        <div class="dialog__footer">
                            <button
                                type="button"
                                class="btn btn-primary"
                                wire:click="addLinePackage"
                                @disabled(! ($selectedPack['inStock'] ?? false))
                                data-testid="cart-product-dialog-add"
                            >
                                Add to Cart
                                <x-storefront.icon name="plus" class="icon-3" />
                            </button>
                        </div>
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
    requestAnimationFrame(adjustGiftLabelOverlaps);
    window.addEventListener('resize', adjustGiftLabelOverlaps);
    if (window.Livewire) {
        window.Livewire.hook('morph.updated', () => requestAnimationFrame(adjustGiftLabelOverlaps));
    }
</script>
@endscript
