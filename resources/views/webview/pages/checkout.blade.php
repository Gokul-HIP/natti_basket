@php
    $fmt = [\App\Livewire\Webview\Concerns\InteractsWithWebview::class, 'formatPaise'];
    $lines = $summary['lines'] ?? [];
    $basketLines = $summary['basket_lines'] ?? [];
    $hasLines = (bool) ($totals['has_lines'] ?? false);
    $totalQty = (int) ($totals['total_quantity'] ?? 0);
    $delivery = $totals['delivery'] ?? [];
    $place = $selectedAddress
        ? collect([$selectedAddress->city, $selectedAddress->pincode])->filter()->implode(' ')
        : '';
@endphp
<div>
    <main id="main" data-testid="checkout-main">
        <div class="wrap page-pad">
            <div class="page-head">
                <div>
                    <nav class="eyebrow" aria-label="Breadcrumb">
                        <a href="{{ route('whatsapp.webview.cart') }}">01</a> /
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
                        <a class="btn btn-primary" href="{{ route('whatsapp.webview.home') }}">Browse Fresh Produce</a>
                        <a class="btn btn-outline" href="{{ route('whatsapp.webview.cart') }}">View Basket</a>
                    </div>
                </section>
            @else
                @if ($summary['has_stock_issue'] ?? false)
                    <div class="stock-banner" role="alert" data-testid="checkout-stock-banner">
                        @include('webview.partials.icon', ['name' => 'alert-triangle', 'class' => 'icon-4'])
                        <div>
                            <b>Some items are not available in the quantity you chose</b>
                            @foreach ($summary['stock_messages'] as $stockMessage)
                                <p>{{ $stockMessage }}</p>
                            @endforeach
                            <p><b>{{ \App\Services\CartAvailabilityService::HINT }}.</b> <a href="{{ route('whatsapp.webview.cart') }}">Go to basket</a></p>
                        </div>
                    </div>
                @endif

                <div class="checkout-layout">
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
                                    <span class="empty-icon">
                                        @include('webview.partials.icon', ['name' => 'map-pin', 'class' => 'icon-5'])
                                    </span>
                                    <h3>No delivery address yet</h3>
                                    <p>Add an address to continue with your order. Your basket stays as it is.</p>
                                    <div class="no-address__actions">
                                        <a class="btn btn-primary" href="{{ route('whatsapp.webview.address', ['mode' => 'new', 'from' => 'checkout']) }}">Add Address</a>
                                        @if ($addresses->isNotEmpty())
                                            <button type="button" class="change-btn" data-sheet aria-haspopup="dialog">Choose Address</button>
                                        @endif
                                    </div>
                                </div>
                            @else
                                <div data-testid="checkout-address">
                                    <dl class="address-fields">
                                        <div><dt>Customer Full Name</dt><dd>{{ $selectedAddress->recipient_name }}</dd></div>
                                        <div><dt>Mobile Number</dt><dd>{{ $selectedAddress->recipient_mobile }}</dd></div>
                                        <div><dt>Address Line 1</dt><dd>{{ $selectedAddress->address_line_1 }}</dd></div>
                                        @if ($selectedAddress->address_line_2)
                                            <div><dt>Address Line 2</dt><dd>{{ $selectedAddress->address_line_2 }}</dd></div>
                                        @endif
                                        <div><dt>Area / Locality</dt><dd>{{ $selectedAddress->area ?? '—' }}</dd></div>
                                        <div><dt>City</dt><dd>{{ $selectedAddress->city ?? '—' }}</dd></div>
                                        <div><dt>PIN Code</dt><dd>{{ $selectedAddress->pincode }}</dd></div>
                                    </dl>

                                    <div class="address-compact">
                                        <p><b>{{ $selectedAddress->recipient_name }}</b> • {{ $selectedAddress->recipient_mobile }}</p>
                                        <p>{{ collect([$selectedAddress->address_line_1, $selectedAddress->address_line_2])->filter()->implode(', ') }}</p>
                                        <p>{{ collect([$selectedAddress->area, $selectedAddress->city])->filter()->implode(', ') }} – {{ $selectedAddress->pincode }}</p>
                                    </div>

                                    @if ($selectedAddress->landmark)
                                        <p class="address-extra">Landmark: {{ $selectedAddress->landmark }}</p>
                                    @endif
                                    @if ($selectedAddress->delivery_instructions)
                                        <p class="address-extra">Drop-off note: {{ $selectedAddress->delivery_instructions }}</p>
                                    @endif

                                    @if (! $selectedServiceable)
                                        <p class="field-error" role="alert">This address is not currently serviceable. Please choose or add a serviceable address.</p>
                                    @endif

                                    @error('customerAddressId')
                                        <p class="field-error" role="alert">{{ $message }}</p>
                                    @enderror

                                    <div class="address-foot">
                                        <span class="chips">
                                            <span class="chip">{{ $selectedAddress->displayLabel() }}</span>
                                            @if ($selectedAddress->is_default)
                                                <span class="chip chip--solid">Default</span>
                                            @endif
                                        </span>
                                        <button type="button" class="change-btn" data-sheet aria-haspopup="dialog">Change Address</button>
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
                                        wire:click="selectDeliveryDate('{{ $date['iso'] }}')"
                                        data-date="{{ $date['iso'] }}"
                                        aria-pressed="{{ $activeDate ? 'true' : 'false' }}"
                                        aria-label="{{ $date['fullLabel'] }}"
                                        class="date-btn{{ $activeDate ? ' is-active' : '' }}"
                                    >
                                        <span>{{ $date['eyebrow'] }}</span>
                                        <b>{{ $dayDisplay }}</b>
                                        <b>{{ $date['monthShort'] }}</b>
                                    </button>
                                @endforeach
                            </div>
                            @error('scheduledDeliveryDate')
                                <p class="field-error" role="alert">{{ $message }}</p>
                            @enderror

                            <p class="group-label">Available Time Slots</p>
                            @if ($availableDeliverySlots === [])
                                <p class="review-hint" data-testid="checkout-slots-empty" role="status">
                                    No delivery time slots are available for the selected address and date. Please choose another date or update your address.
                                </p>
                            @else
                                <div class="slot-grid" role="radiogroup" aria-label="Available Time Slots" data-testid="checkout-slot-grid">
                                    @foreach ($availableDeliverySlots as $slotOption)
                                        @php
                                            $activeSlot = $deliverySlot === $slotOption['value'];
                                        @endphp
                                        <button
                                            type="button"
                                            role="radio"
                                            wire:key="checkout-slot-{{ $slotOption['value'] }}"
                                            wire:click="selectDeliverySlot('{{ $slotOption['value'] }}')"
                                            data-slot="{{ $slotOption['value'] }}"
                                            data-testid="checkout-slot-{{ $slotOption['value'] }}"
                                            aria-checked="{{ $activeSlot ? 'true' : 'false' }}"
                                            class="slot-btn{{ $activeSlot ? ' is-active' : '' }}"
                                        >
                                            @include('webview.partials.icon', [
                                                'name' => $slotOption['value'] === 'evening' ? 'moon' : 'sun',
                                                'class' => 'icon-5',
                                            ])
                                            <span class="slot-btn__text">
                                                <b>{{ $slotOption['label'] }}</b>
                                                <small>{{ $slotOption['window'] }}</small>
                                            </span>
                                            <span class="radio-dot" aria-hidden="true">
                                                @if ($activeSlot)
                                                    @include('webview.partials.icon', ['name' => 'check', 'class' => 'icon-3'])
                                                @endif
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                                @if ($delivery['is_configured'] ?? false)
                                    <p class="slot-hint" data-testid="checkout-delivery-fee-note">
                                        Delivery fee: <b>{{ (int) $totals['delivery_paise'] > 0 ? $fmt((int) $totals['delivery_paise']) : 'Free' }}</b>
                                    </p>
                                @endif
                            @endif
                            @error('deliverySlot')
                                <p class="field-error" role="alert" data-testid="checkout-slot-error">{{ $message }}</p>
                            @enderror

                            <label class="group-label" for="instructions">Delivery Instructions <span>(Optional)</span></label>
                            <textarea
                                id="instructions"
                                wire:model.blur="deliveryInstructions"
                                rows="2"
                                maxlength="500"
                                placeholder="e.g. Leave the basket with the security guard or ring the bell once."
                            ></textarea>
                            @error('deliveryInstructions')
                                <p class="field-error" role="alert">{{ $message }}</p>
                            @enderror

                            @if ($couponsEnabled)
                                <p class="group-label">Coupon</p>
                                <div class="coupon-box" data-testid="checkout-coupon">
                                    @if (($totals['available_automatic_offers'] ?? []) !== [])
                                        <div class="coupon-offers" data-testid="checkout-coupon-offers">
                                            @foreach ($totals['available_automatic_offers'] as $offer)
                                                {{-- The applied offer is shown once, in the applied block below. --}}
                                                @continue($totals['applied_coupon_code'] !== '' && strtoupper($totals['applied_coupon_code']) === strtoupper($offer['code']))
                                                @php $offerEligible = (bool) ($offer['is_eligible'] ?? true); @endphp
                                                <div class="coupon-offer {{ $offerEligible ? '' : 'is-ineligible' }}" wire:key="checkout-offer-{{ $offer['code'] }}" data-testid="checkout-coupon-offer-{{ $offer['code'] }}">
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
                                                            <span class="coupon-offer__status" title="{{ $offer['ineligible_message'] ?? '' }}" data-testid="checkout-coupon-offer-status-{{ $offer['code'] }}">{{ $offer['ineligible_label'] ?? 'Not eligible' }}</span>
                                                        @else
                                                        <button
                                                            type="button"
                                                            class="btn btn-outline coupon-action-btn"
                                                            wire:click="useAutomaticOffer('{{ $offer['code'] }}')"
                                                            wire:loading.attr="disabled"
                                                            wire:target="useAutomaticOffer"
                                                            data-testid="checkout-coupon-offer-use-{{ $offer['code'] }}"
                                                        >
                                                            <span class="btn-label" wire:loading.remove wire:target="useAutomaticOffer">Use</span>
                                                            <span class="btn-loading" wire:loading.inline-flex wire:target="useAutomaticOffer">
                                                                <span class="btn-spinner" aria-hidden="true"></span>
                                                                Applying…
                                                            </span>
                                                        </button>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="coupon-row">
                                        <label class="sr-only" for="checkout-coupon-code">Coupon code</label>
                                        <input
                                            id="checkout-coupon-code"
                                            type="text"
                                            maxlength="32"
                                            autocomplete="off"
                                            placeholder="Enter coupon code"
                                            wire:model="couponCodeInput"
                                            data-testid="checkout-coupon-input"
                                        >
                                        <button
                                            type="button"
                                            class="btn btn-outline coupon-action-btn"
                                            wire:click="applyCoupon"
                                            wire:loading.attr="disabled"
                                            wire:target="applyCoupon"
                                            data-testid="checkout-coupon-apply"
                                        >
                                            <span class="btn-label" wire:loading.remove wire:target="applyCoupon">Apply</span>
                                            <span class="btn-loading" wire:loading.inline-flex wire:target="applyCoupon">
                                                <span class="btn-spinner" aria-hidden="true"></span>
                                                Applying…
                                            </span>
                                        </button>
                                    </div>

                                    @if ($totals['applied_coupon_code'] !== '')
                                        <div class="coupon-applied" data-testid="checkout-coupon-applied">
                                            <div>
                                                <b>{{ $totals['applied_coupon_title'] }} <code class="coupon-code-chip">{{ $totals['applied_coupon_code'] }}</code></b>
                                                <span data-testid="checkout-coupon-applied-detail">Applied · Saving {{ $fmt((int) $totals['coupon_discount_paise']) }}</span>
                                            </div>
                                            <button type="button" class="btn btn-outline" wire:click="removeCoupon" data-testid="checkout-coupon-remove">Remove</button>
                                        </div>
                                    @endif

                                    @error('couponCodeInput')
                                        <p class="field-error" role="alert" data-testid="checkout-coupon-error">{{ $message }}</p>
                                    @enderror
                                    @if ($couponMessage !== '')
                                        <p class="review-hint" role="status" data-testid="checkout-coupon-message">{{ $couponMessage }}</p>
                                    @elseif (($totals['coupon_application_message'] ?? '') !== '')
                                        <p class="review-hint" role="status" data-testid="checkout-coupon-message">{{ $totals['coupon_application_message'] }}</p>
                                    @endif
                                </div>
                            @endif
                        </section>
                    </div>

                    <aside class="summary-card" aria-label="Order Review" data-testid="checkout-review">
                        <div class="review-head">
                            <span class="step-num" aria-hidden="true">3</span>
                            <h2>Order Review</h2>
                            <span>{{ $totalQty }} {{ $totalQty === 1 ? 'Item' : 'Items' }}</span>
                        </div>

                        <ul class="review-lines">
                            @foreach ($lines as $line)
                                @php
                                    $rImg = ($line['image_url'] ?? '') === \App\Services\StorefrontCatalogueService::FALLBACK_IMAGE
                                        ? asset('webview/images/hero-basket.jpg')
                                        : ($line['image_url'] ?? asset('webview/images/hero-basket.jpg'));
                                @endphp
                                <li>
                                    <img src="{{ $rImg }}" alt="" width="46" height="46">
                                    <div>
                                        <b>{{ $line['name'] }}</b>
                                        <span>
                                            {{ (int) $line['quantity'] }} × {{ $line['package_label'] }}
                                            @if ($line['unit_price_paise'] !== null)
                                                • {{ $fmt((int) $line['unit_price_paise']) }}
                                            @endif
                                        </span>
                                        @if (! empty($line['stock_label']))
                                            <span
                                                class="{{ ($line['stock_status'] ?? 'ok') === 'ok' ? 'stock-ok' : 'stock-bad' }}"
                                                data-testid="checkout-line-stock-{{ $line['id'] }}"
                                                data-stock-status="{{ $line['stock_status'] ?? '' }}"
                                            >{{ $line['stock_label'] }}</span>
                                        @endif
                                    </div>
                                    <strong>{{ $line['line_total_paise'] !== null ? $fmt((int) $line['line_total_paise']) : '—' }}</strong>
                                </li>
                            @endforeach

                            @foreach ($basketLines as $bLine)
                                @php
                                    $bImg = ($bLine['image_url'] ?? '') === \App\Services\StorefrontCatalogueService::FALLBACK_IMAGE
                                        ? asset('webview/images/hero-basket.jpg')
                                        : ($bLine['image_url'] ?? asset('webview/images/hero-basket.jpg'));
                                @endphp
                                <li>
                                    <img src="{{ $bImg }}" alt="" width="46" height="46">
                                    <div>
                                        <b>{{ $bLine['name'] }}</b>
                                        <span>{{ (int) $bLine['quantity'] }} × Weekly Basket</span>
                                    </div>
                                    <strong>{{ $fmt((int) ($bLine['line_total_paise'] ?? 0)) }}</strong>
                                </li>
                            @endforeach

                            @foreach ($claimedGifts as $gift)
                                <li>
                                    <span class="gift-mini">
                                        @include('webview.partials.icon', ['name' => 'gift', 'class' => 'icon-5'])
                                    </span>
                                    <div>
                                        <b>{{ $gift['display_name'] }}</b>
                                        <span>{{ $gift['package_label'] }} • Unlocked milestone reward</span>
                                    </div>
                                    <strong class="text-primary">FREE</strong>
                                </li>
                            @endforeach
                        </ul>

                        <dl class="totals">
                            <div>
                                <dt>Item Subtotal</dt>
                                <dd>{{ $fmt((int) $totals['merchandise_subtotal_paise']) }}</dd>
                            </div>
                            @if ((int) ($totals['deal_discount_paise'] ?? 0) > 0)
                                <div>
                                    <dt>Deal Savings</dt>
                                    <dd class="is-good">-{{ $fmt((int) $totals['deal_discount_paise']) }}</dd>
                                </div>
                            @endif
                            @if ((int) ($totals['coupon_discount_paise'] ?? 0) > 0)
                                <div>
                                    <dt>Coupon ({{ $totals['applied_coupon_code'] }})</dt>
                                    <dd class="is-good">-{{ $fmt((int) $totals['coupon_discount_paise']) }}</dd>
                                </div>
                            @endif
                            <div>
                                <dt>Farm Packaging</dt>
                                <dd class="is-good">Free</dd>
                            </div>
                            <div>
                                <dt>Delivery Fee</dt>
                                <dd class="{{ ($delivery['is_free'] ?? false) ? 'is-good' : '' }}">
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
                            @if ($walletAppliedPaise > 0)
                                <div>
                                    <dt>Wallet</dt>
                                    <dd class="is-good" data-testid="checkout-wallet-applied">-{{ $fmt($walletAppliedPaise) }}</dd>
                                </div>
                                <div class="totals__grand">
                                    <dt>To Pay</dt>
                                    <dd data-testid="checkout-to-pay">{{ $fmt($payableAfterWalletPaise) }}</dd>
                                </div>
                            @endif
                        </dl>

                        <x-wallet-checkout-row :summary="$walletSummary" />
                        @error('wallet')
                            @if ($message !== $paymentMessage)
                                <p class="field-error" role="alert">{{ $message }}</p>
                            @endif
                        @enderror

                        <x-referral-checkout-box :state="$referralState" :message="$referralMessage" />

                        <x-cashback-hint :hint="$cashbackHint" />

                        @if ($totals['below_minimum'])
                            <div class="min-note" role="status" data-testid="checkout-minimum-note">
                                @include('webview.partials.icon', ['name' => 'alert-triangle', 'class' => 'icon-4'])
                                <div>
                                    <p><b>Minimum order value is {{ $fmt((int) $totals['minimum_order_value_paise']) }}</b></p>
                                    <p>Add <b>{{ $fmt((int) $totals['remaining_to_minimum_paise']) }}</b> more to proceed with checkout.</p>
                                    <a href="{{ route('whatsapp.webview.home') }}">Browse fresh produce</a>
                                </div>
                            </div>
                        @endif

                        @if ($selectedAddress === null && ! $totals['below_minimum'])
                            <p class="review-hint" role="status">Add a delivery address to continue.</p>
                        @endif

                        @php
                            $payDisabled = $totals['below_minimum']
                                || $selectedAddress === null
                                || ! $selectedServiceable
                                || ! $hasDeliverySlot
                                || (bool) ($summary['has_unavailable'] ?? false);
                        @endphp

                        @if ($selectedAddress !== null && ! $hasDeliverySlot && ! $totals['below_minimum'])
                            <p class="review-hint" role="status" data-testid="checkout-slot-hint">Choose a delivery time slot to continue.</p>
                        @endif

                        @if ($summary['has_stock_issue'] ?? false)
                            <p class="field-error" role="alert" data-testid="checkout-unavailable-note">{{ \App\Services\CartAvailabilityService::HINT }}</p>
                        @elseif ($summary['has_unavailable'] ?? false)
                            <p class="field-error" role="alert" data-testid="checkout-unavailable-note">Remove unavailable items from your basket before paying.</p>
                        @endif

                        @if ($paymentMessage !== '')
                            <p class="field-error" role="alert" data-testid="checkout-payment-message">{{ $paymentMessage }}</p>
                        @endif
                        @error('payment')
                            @if ($message !== $paymentMessage)
                                <p class="field-error" role="alert">{{ $message }}</p>
                            @endif
                        @enderror

                        <button
                            type="button"
                            class="place-btn"
                            wire:click="startPayment"
                            wire:loading.attr="disabled"
                            wire:target="startPayment"
                            @disabled($payDisabled)
                            data-testid="checkout-pay-btn"
                        >
                            {{ $walletAppliedPaise > 0 && $payableAfterWalletPaise === 0 ? 'Place order with wallet' : 'Pay '.$fmt($payableAfterWalletPaise) }}
                        </button>
                        <p class="pay-soon-note" data-testid="payment-secure-note">Secure online payment via Razorpay — UPI, cards and netbanking.</p>

                        <a class="continue-link" href="{{ route('whatsapp.webview.cart') }}">
                            @include('webview.partials.icon', ['name' => 'arrow-left', 'class' => 'icon-3'])
                            Back to Basket
                        </a>
                    </aside>
                </div>
            @endif
        </div>
    </main>

    @include('webview.partials.address-sheet', [
        'addresses' => $addresses,
        'selectedAddress' => $selectedAddress,
    ])
</div>
