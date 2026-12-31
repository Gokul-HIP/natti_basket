@extends('whatsapp-m.layout')

@section('content')
@php
    $fmt = [\App\Http\Controllers\WhatsAppMobileController::class, 'formatPaise'];
    $hasLines = (bool) ($totals['has_lines'] ?? false);
    $place = $selectedAddress
        ? collect([$selectedAddress->city, $selectedAddress->pincode])->filter()->implode(' ')
        : '';
    $delivery = $totals['delivery'] ?? [];
@endphp
<main id="main" data-testid="checkout-main">
    <div class="wrap page-pad">
        <div class="page-head">
            <div>
                <nav class="eyebrow" aria-label="Breadcrumb">
                    <a href="{{ mUrl('cart', $mToken) }}">01</a> /
                    <span aria-current="page">Checkout{{ $place !== '' ? ' • '.$place : '' }}</span>
                </nav>
                <h1 class="display-title">Complete Your Basket</h1>
            </div>
            <div class="head-pills">
                <span class="fresh-pill">
                    @include('webview.partials.icon', ['name' => 'check-circle-2', 'class' => 'icon-4 icon-fill'])
                    Farm-to-Kitchen Freshness Guaranteed
                </span>
            </div>
        </div>

        @if (! $hasLines)
            <section class="empty">
                <span class="empty-icon">
                    @include('webview.partials.icon', ['name' => 'shopping-bag', 'class' => 'icon-5'])
                </span>
                <h2>Your basket is empty</h2>
                <p>Add farm-fresh vegetables to your basket before proceeding to checkout.</p>
                <div class="empty__actions">
                    <a class="btn btn-primary" href="{{ mUrl('', $mToken) }}">Browse Fresh Produce</a>
                    <a class="btn btn-outline" href="{{ mUrl('cart', $mToken) }}">View Basket</a>
                </div>
            </section>
        @else
            <form id="m-checkout-form" class="checkout-layout" data-m-ajax-form>
                <input type="hidden" name="customer_address_id" value="{{ $selectedAddress?->id ?? 0 }}" data-m-selected-address-input>
                <input type="hidden" name="coupon_code" value="{{ $totals['applied_coupon_code'] }}" data-m-coupon-hidden>
                <input type="hidden" name="scheduled_delivery_date" value="{{ $scheduledDeliveryDate }}" data-m-date-hidden>
                <input type="hidden" name="delivery_slot" value="{{ $deliverySlot }}" data-m-slot-hidden>

                <div class="stack">
                    <section class="plain-card" aria-label="Delivery Address">
                        <div class="step-head">
                            <span class="step-num" aria-hidden="true">1</span>
                            <div>
                                <h2>Delivery Address</h2>
                                <p>Where should we drop your morning harvest?</p>
                            </div>
                            <span class="step-tag">Step 1 of 2</span>
                        </div>

                        @if ($selectedAddress === null)
                            <div class="no-address" data-testid="checkout-no-address">
                                <span class="empty-icon">@include('webview.partials.icon', ['name' => 'map-pin', 'class' => 'icon-5'])</span>
                                <h3>No delivery address yet</h3>
                                <p>Add an address to continue with your order. Your basket stays as it is.</p>
                                <div class="no-address__actions">
                                    <a class="btn btn-primary" href="{{ mUrl('address', $mToken, ['mode' => 'new', 'from' => 'checkout']) }}">Add Address</a>
                                </div>
                            </div>
                        @else
                            <div data-testid="checkout-address" data-m-selected-card>
                                <div class="address-compact">
                                    <p>
                                        <b data-m-sel-name>{{ $selectedAddress->recipient_name }}</b> •
                                        <span data-m-sel-mobile>{{ $selectedAddress->recipient_mobile }}</span>
                                    </p>
                                    <p data-m-sel-address>{{ $selectedAddress->formattedAddress() }}</p>
                                </div>

                                @if (! $selectedServiceable)
                                    <p class="field-error" role="alert">This address is not currently serviceable. Please choose or add a serviceable address.</p>
                                @endif

                                <div class="address-foot">
                                    <span class="chips">
                                        <span class="chip" data-m-sel-type>{{ $selectedAddress->displayLabel() }}</span>
                                        <span class="chip chip--solid" data-m-sel-default @if (! $selectedAddress->is_default) hidden @endif>Default</span>
                                    </span>
                                    <button type="button" class="change-btn" data-m-open-sheet aria-haspopup="dialog" aria-controls="address-sheet" data-testid="checkout-change-address">Change</button>
                                </div>
                            </div>
                        @endif
                    </section>

                    <section class="plain-card" aria-label="Delivery Details">
                        <div class="step-head">
                            <span class="step-num" aria-hidden="true">2</span>
                            <div>
                                <h2>Delivery Details</h2>
                                <p>Choose a harvest window that suits your kitchen</p>
                            </div>
                            <span class="step-tag">Step 2 of 2</span>
                        </div>

                        <p class="group-label">Delivery Date</p>
                        <div class="date-grid" role="group" aria-label="Delivery Date" data-testid="checkout-date-grid">
                            @foreach ($dates as $idx => $date)
                                @php
                                    $activeDate = $scheduledDeliveryDate === $date['iso'];
                                    $dayDisplay = $idx === 0 ? $date['weekdayShort'].', '.$date['dayNumber'] : $date['dayNumber'];
                                @endphp
                                <button
                                    type="button"
                                    data-m-date-btn="{{ $date['iso'] }}"
                                    aria-pressed="{{ $activeDate ? 'true' : 'false' }}"
                                    class="date-btn{{ $activeDate ? ' is-active' : '' }}"
                                >
                                    <span>{{ $date['eyebrow'] }}</span>
                                    <b>{{ $dayDisplay }}</b>
                                    <b>{{ $date['monthShort'] }}</b>
                                </button>
                            @endforeach
                        </div>

                        <p class="group-label">Available Time Slots</p>
                        <div class="slot-grid" role="radiogroup" aria-label="Available Time Slots" data-testid="checkout-slot-grid">
                            @foreach ($availableDeliverySlots as $slotOption)
                                @php $activeSlot = $deliverySlot === $slotOption['value']; @endphp
                                <button
                                    type="button"
                                    role="radio"
                                    data-m-slot-btn="{{ $slotOption['value'] }}"
                                    data-testid="checkout-slot-{{ $slotOption['value'] }}"
                                    aria-checked="{{ $activeSlot ? 'true' : 'false' }}"
                                    class="slot-btn{{ $activeSlot ? ' is-active' : '' }}"
                                >
                                    @include('webview.partials.icon', [
                                        'name' => $slotOption['value'] === 'evening' ? 'moon' : 'sun',
                                        'class' => 'icon-5',
                                    ])
                                    <span class="slot-btn__copy">
                                        <b>{{ $slotOption['label'] }}</b>
                                    </span>
                                </button>
                            @endforeach
                        </div>

                        <label class="group-label" for="m-instructions">Delivery Instructions <span>(Optional)</span></label>
                        <textarea
                            id="m-instructions"
                            name="delivery_instructions"
                            rows="3"
                            maxlength="500"
                            placeholder="e.g. Leave with the security guard"
                        >{{ $deliveryInstructions }}</textarea>

                        @if ($couponsEnabled)
                            <p class="group-label">Coupon</p>
                            <div class="coupon-box" data-testid="checkout-coupon">
                                <div class="coupon-applied" data-m-coupon-applied @if ($totals['applied_coupon_code'] === '') hidden @endif>
                                    <div>
                                        <b data-m-coupon-applied-code>{{ $totals['applied_coupon_code'] }}</b>
                                        <span class="muted">Applied</span>
                                    </div>
                                    <button type="button" class="btn btn-outline coupon-action-btn" data-m-remove-coupon>Remove</button>
                                </div>

                                <div class="coupon-input-row" data-m-coupon-entry @if ($totals['applied_coupon_code'] !== '') hidden @endif>
                                    <div class="control">
                                        <input id="m-coupon-input" type="text" placeholder="Enter coupon code" value="">
                                    </div>
                                    <button type="button" class="btn btn-outline coupon-action-btn" data-m-apply-coupon>Apply</button>
                                </div>

                                <p class="field-error" data-m-coupon-msg @if ($totals['coupon_removed_message'] === '') hidden @endif>{{ $totals['coupon_removed_message'] }}</p>

                                @if (($totals['available_automatic_offers'] ?? []) !== [])
                                    <div class="coupon-offers" data-testid="checkout-coupon-offers">
                                        @foreach ($totals['available_automatic_offers'] as $offer)
                                            @php $offerEligible = (bool) ($offer['is_eligible'] ?? true); @endphp
                                            <div class="coupon-offer {{ $offerEligible ? '' : 'is-ineligible' }}" data-testid="checkout-coupon-offer-{{ $offer['code'] }}">
                                                <div class="coupon-offer__body">
                                                    <div class="coupon-offer__head">
                                                        <b>{{ $offer['title'] }}</b>
                                                        <code class="coupon-code-chip">{{ $offer['code'] }}</code>
                                                    </div>
                                                    <p class="coupon-offer__save">Save {{ $fmt((int) $offer['benefit_paise']) }}</p>
                                                    @if (filled($offer['description'] ?? null))
                                                        <p class="coupon-offer__meta">{{ $offer['description'] }}</p>
                                                    @endif
                                                </div>
                                                <div class="coupon-offer__actions">
                                                    @if (! $offerEligible)
                                                        <span class="coupon-offer__status">{{ $offer['ineligible_label'] ?? 'Not eligible' }}</span>
                                                    @else
                                                        <button type="button" class="btn btn-outline coupon-action-btn" data-m-apply-coupon data-code="{{ $offer['code'] }}">Use</button>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif
                    </section>
                </div>

                @php
                    $coLines = $summary['lines'] ?? [];
                    $coBasketLines = $summary['basket_lines'] ?? [];
                    $coGifts = $claimedGifts ?? [];
                    $reviewTotalCount = count($coLines) + count($coBasketLines) + count($coGifts);
                    $reviewHasToggle = $reviewTotalCount > 5;
                    $reviewIdx = 0;
                    $walletState = (string) ($walletSummary['state'] ?? \App\Services\WalletCheckoutPolicy::STATE_EMPTY);
                    $walletCanUse = (int) ($walletSummary['usable_paise'] ?? 0) > 0;
                    $walletHintText = match ($walletState) {
                        \App\Services\WalletCheckoutPolicy::STATE_EMPTY => 'Cashback you earn can be used here',
                        \App\Services\WalletCheckoutPolicy::STATE_TOO_SMALL => "Wallet can't be used on an order this small",
                        \App\Services\WalletCheckoutPolicy::STATE_CAPPED => 'You can use up to '.$fmt((int) ($walletSummary['usable_paise'] ?? 0)).' on this order (at least '.$fmt((int) ($walletSummary['minimum_order_paise'] ?? 0)).' must be paid online)',
                        default => '',
                    };
                @endphp

                <aside class="plain-card summary-card" aria-label="Order Review" data-testid="checkout-order-review">
                    <div class="review-head">
                        <span class="step-num" aria-hidden="true">3</span>
                        <h2>Order Review</h2>
                    </div>

                    <ul class="review-lines review-lines--compact" data-review-list>
                        @foreach ($coLines as $line)
                            @php
                                $isExtra = $reviewHasToggle && $reviewIdx >= 4;
                                $reviewIdx++;
                                $rImg = $line['image_url'] ?? '';
                                if ($rImg === \App\Services\StorefrontCatalogueService::FALLBACK_IMAGE) {
                                    $rImg = asset('webview/images/hero-basket.jpg');
                                }
                            @endphp
                            <li @if ($isExtra) hidden data-review-extra @endif>
                                <span class="review-line__thumb{{ $rImg === '' ? ' is-placeholder' : '' }}">
                                    @if ($rImg !== '')
                                        <img src="{{ $rImg }}" alt="{{ $line['name'] }}" width="40" height="40">
                                    @else
                                        <x-storefront.icon name="shopping-basket" class="icon-4" />
                                    @endif
                                </span>
                                <div class="review-line__copy">
                                    <b>{{ $line['name'] }}</b>
                                    <span>{{ $line['quantity'] }} × {{ $line['package_label'] }}</span>
                                    @if (! empty($line['stock_label']))
                                        <span class="review-line__stock {{ ($line['stock_status'] ?? 'ok') === 'ok' ? 'is-ok' : 'is-bad' }}">{{ $line['stock_label'] }}</span>
                                    @endif
                                </div>
                                <strong>{{ $fmt((int) ($line['line_total_paise'] ?? 0)) }}</strong>
                            </li>
                        @endforeach
                        @foreach ($coBasketLines as $basketLine)
                            @php
                                $isExtra = $reviewHasToggle && $reviewIdx >= 4;
                                $reviewIdx++;
                                $bImg = $basketLine['image_url'] ?? '';
                                if ($bImg === \App\Services\StorefrontCatalogueService::FALLBACK_IMAGE) {
                                    $bImg = asset('webview/images/hero-basket.jpg');
                                }
                            @endphp
                            <li @if ($isExtra) hidden data-review-extra @endif>
                                <span class="review-line__thumb{{ $bImg === '' ? ' is-placeholder' : '' }}">
                                    @if ($bImg !== '')
                                        <img src="{{ $bImg }}" alt="{{ $basketLine['name'] }}" width="40" height="40">
                                    @else
                                        <x-storefront.icon name="shopping-basket" class="icon-4" />
                                    @endif
                                </span>
                                <div class="review-line__copy">
                                    <b>{{ $basketLine['name'] }}</b>
                                    <span>{{ $basketLine['quantity'] }} × basket</span>
                                </div>
                                <strong>{{ $fmt((int) ($basketLine['line_total_paise'] ?? 0)) }}</strong>
                            </li>
                        @endforeach
                        @foreach ($coGifts as $gift)
                            @php
                                $isExtra = $reviewHasToggle && $reviewIdx >= 4;
                                $reviewIdx++;
                            @endphp
                            <li @if ($isExtra) hidden data-review-extra @endif data-testid="checkout-gift-line-{{ (int) ($gift['id'] ?? 0) }}">
                                <span class="review-line__thumb is-gift">
                                    <x-storefront.icon name="gift" class="icon-4" />
                                </span>
                                <div class="review-line__copy">
                                    <b>{{ $gift['display_name'] ?? 'Free gift' }}</b>
                                    <span>Free gift</span>
                                </div>
                                <strong class="is-good">FREE</strong>
                            </li>
                        @endforeach
                    </ul>

                    @if ($reviewHasToggle)
                        <button
                            type="button"
                            class="review-toggle"
                            data-review-toggle
                            data-total-count="{{ $reviewTotalCount }}"
                            aria-expanded="false"
                        >
                            Show all {{ $reviewTotalCount }} items
                        </button>
                    @endif

                    <dl class="totals">
                        <div>
                            <dt>Item Subtotal</dt>
                            <dd data-m-co-subtotal>{{ $fmt((int) $totals['merchandise_subtotal_paise']) }}</dd>
                        </div>
                        <div data-m-co-deal-row @if ((int) ($totals['deal_discount_paise'] ?? 0) <= 0) hidden @endif>
                            <dt>Deal Savings</dt>
                            <dd class="is-good" data-m-co-deal>−{{ $fmt((int) ($totals['deal_discount_paise'] ?? 0)) }}</dd>
                        </div>
                        <div data-m-co-coupon-row @if ((int) ($totals['coupon_discount_paise'] ?? 0) <= 0) hidden @endif>
                            <dt>Coupon</dt>
                            <dd class="is-good" data-m-co-coupon>−{{ $fmt((int) ($totals['coupon_discount_paise'] ?? 0)) }}</dd>
                        </div>
                        <div>
                            <dt>Delivery Fee</dt>
                            <dd data-m-co-delivery class="{{ ($delivery['is_free'] ?? false) ? 'is-good' : '' }}">
                                @if (! ($delivery['is_configured'] ?? false))
                                    {{ $delivery['label'] ?? 'Add a delivery address' }}
                                @elseif ($delivery['is_free'] ?? false)
                                    Free
                                @else
                                    {{ $fmt((int) $totals['delivery_paise']) }}
                                @endif
                            </dd>
                        </div>
                        <div class="totals__grand">
                            <dt>Grand Total</dt>
                            <dd data-testid="checkout-grand-total">{{ $fmt((int) $totals['grand_total_paise']) }}</dd>
                        </div>
                        <div data-m-co-wallet-row @if ((int) $walletAppliedPaise <= 0) hidden @endif>
                            <dt>Wallet</dt>
                            <dd class="is-good" data-m-co-wallet>−{{ $fmt((int) $walletAppliedPaise) }}</dd>
                        </div>
                        <div class="totals__grand" data-m-co-payable-row @if ((int) $walletAppliedPaise <= 0) hidden @endif>
                            <dt>To Pay</dt>
                            <dd data-m-co-payable data-testid="checkout-to-pay">{{ $fmt((int) $payableAfterWalletPaise) }}</dd>
                        </div>
                    </dl>

                    <div class="wallet-checkout" data-testid="checkout-wallet" data-state="{{ $walletState }}">
                        <p class="review-hint" data-testid="checkout-wallet-balance">Wallet balance <b data-m-wallet-balance>{{ $fmt((int) ($walletBalancePaise ?? 0)) }}</b></p>
                        <label class="review-hint" data-testid="checkout-wallet-toggle">
                            <input
                                type="checkbox"
                                name="use_wallet"
                                value="1"
                                @checked($useWallet)
                                @disabled(! $walletCanUse)
                                data-m-checkout-refresh
                                data-testid="checkout-use-wallet"
                            />
                            Use wallet balance
                        </label>
                        <p class="review-hint" data-m-wallet-hint data-testid="checkout-wallet-hint" @if ($walletHintText === '') hidden @endif>{{ $walletHintText }}</p>
                    </div>

                    <p id="m-payment-message" class="field-error" role="alert"></p>

                    <button type="submit" class="place-btn" data-m-pay-btn @disabled(! $selectedServiceable || $totals['below_minimum'])>
                        <span class="btn-label">
                            <x-storefront.icon name="lock" class="icon-4" />
                            <span data-m-pay-label>{{ ((int) $walletAppliedPaise > 0 && (int) $payableAfterWalletPaise === 0) ? 'Place Order with Wallet' : 'Place Order & Pay' }}</span>
                        </span>
                    </button>
                    <p class="terms-note" data-testid="payment-secure-note">Pay with UPI, card, or netbanking via Razorpay’s secure Checkout.</p>

                    <a class="continue-link" href="{{ mUrl('cart', $mToken) }}">
                        @include('webview.partials.icon', ['name' => 'arrow-left', 'class' => 'icon-3'])
                        Back to Basket
                    </a>
                </aside>
            </form>

            <div class="bsheet" id="address-sheet" hidden data-testid="address-sheet">
                <div class="bsheet__backdrop" data-m-close-sheet></div>
                <div class="bsheet__panel" role="dialog" aria-modal="true" aria-labelledby="sheet-title" aria-describedby="sheet-desc" tabindex="-1">
                    <div class="bsheet__head">
                        <span class="bsheet__grab" aria-hidden="true"></span>
                        <h2 id="sheet-title">Select Delivery Address</h2>
                        <p id="sheet-desc">This only changes the address for this order.</p>
                        <button type="button" class="bsheet__close" data-m-close-sheet aria-label="Close">
                            @include('webview.partials.icon', ['name' => 'x', 'class' => 'icon-4'])
                        </button>
                    </div>

                    <div class="bsheet__content">
                        <div class="bsheet__list">
                            @if ($addresses->isEmpty())
                                <div class="sheet-empty">
                                    <span class="empty-icon">@include('webview.partials.icon', ['name' => 'map-pin', 'class' => 'icon-5'])</span>
                                    <h3>No saved addresses yet</h3>
                                    <p>Add an address to continue with your order. Your basket stays as it is.</p>
                                </div>
                            @else
                                <div role="radiogroup" aria-label="Saved addresses" class="sheet-options">
                                    @foreach ($addresses as $addr)
                                        @php
                                            $isSel = $selectedAddress?->id === $addr->id;
                                            $typeLabel = $addr->displayLabel();
                                            $lineOne = collect([$addr->address_line_1, $addr->address_line_2])->filter()->implode(', ');
                                            $lineTwo = collect([$addr->area, $addr->city])->filter()->implode(', ').($addr->pincode ? ' – '.$addr->pincode : '');
                                        @endphp
                                        <button
                                            type="button"
                                            role="radio"
                                            aria-checked="{{ $isSel ? 'true' : 'false' }}"
                                            aria-label="{{ $typeLabel }} address, {{ $addr->recipient_name }}"
                                            class="sheet-option{{ $isSel ? ' is-selected' : '' }}"
                                            data-pick="{{ $addr->id }}"
                                            data-m-pick-address
                                            data-address-id="{{ $addr->id }}"
                                            data-label="{{ $typeLabel }}"
                                            data-name="{{ $addr->recipient_name }}"
                                            data-mobile="{{ $addr->recipient_mobile }}"
                                            data-address="{{ $addr->formattedAddress() }}"
                                            data-default="{{ $addr->is_default ? '1' : '0' }}"
                                        >
                                            <span class="sheet-option__body">
                                                <span class="chips">
                                                    <span class="chip">{{ $typeLabel }}</span>
                                                    @if ($addr->is_default)
                                                        <span class="chip chip--solid">Default</span>
                                                    @endif
                                                </span>
                                                <span class="sheet-option__name">
                                                    <b>{{ $addr->recipient_name }}</b>
                                                    <span>{{ $addr->recipient_mobile }}</span>
                                                </span>
                                                <span class="sheet-option__line">{{ $lineOne }}</span>
                                                <span class="sheet-option__line">{{ $lineTwo }}</span>
                                                @if ($addr->landmark)
                                                    <span class="sheet-option__line">Landmark: {{ $addr->landmark }}</span>
                                                @endif
                                            </span>
                                            <span class="radio-dot" aria-hidden="true">
                                                @include('webview.partials.icon', ['name' => 'check', 'class' => 'icon-3'])
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div class="bsheet__foot">
                            <a class="sheet-add" href="{{ mUrl('address', $mToken, ['mode' => 'new', 'from' => 'checkout']) }}">
                                @include('webview.partials.icon', ['name' => 'plus', 'class' => 'icon-4'])
                                Add New Address
                            </a>
                            @if ($addresses->isNotEmpty())
                                <a class="sheet-manage" href="{{ mUrl('address', $mToken, ['from' => 'checkout']) }}">
                                    Manage saved addresses
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</main>
@endsection
