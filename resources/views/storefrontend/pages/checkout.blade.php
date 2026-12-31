<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="checkout-main">
        <div class="wrap page-pad">
            <div class="page-head">
                <div>
                    <nav class="eyebrow" aria-label="Breadcrumb">
                        <a href="{{ route('storefront.cart') }}">01</a> / <span aria-current="page">Checkout</span>
                    </nav>
                    <h1 class="display-title">Complete Your Basket</h1>
                </div>
            </div>

            @php
                $lines = $summary['lines'] ?? [];
                $basketLines = $summary['basket_lines'] ?? [];
                $hasLines = $lines !== [] || $basketLines !== [];
                $hasStockIssue = (bool) ($summary['has_unavailable'] ?? false);
                $formatPaise = static function (int $paise): string {
                    $rupees = $paise / 100;

                    return '₹'.number_format($rupees, fmod($rupees, 1.0) === 0.0 ? 0 : 2);
                };
            @endphp

            @error('payment')
                <p class="submit-error" role="alert" data-testid="checkout-top-payment-error">{{ $message }}</p>
            @enderror
            @error('cart')
                <p class="submit-error" role="alert" data-testid="checkout-top-cart-error">{{ $message }}</p>
            @enderror
            @if ($paymentMessage !== '' && ! $hasLines)
                <p class="submit-error" role="status" data-testid="checkout-payment-message">{{ $paymentMessage }}</p>
            @endif

            @if (! $hasLines && ! $awaitingGateway)
                <section class="empty" data-testid="checkout-empty">
                    <h2>Your basket is empty</h2>
                    <p>Add farm-fresh vegetables to your basket before proceeding to checkout.</p>
                    <div class="empty__actions">
                        <a class="btn btn-primary" href="{{ route('storefront.home') }}">Browse Fresh Produce</a>
                        <a class="btn btn-outline" href="{{ route('storefront.cart') }}">View Basket</a>
                    </div>
                </section>
            @else
                @if ($hasStockIssue && ($summary['has_stock_issue'] ?? false))
                    <div class="min-note stock-banner" role="alert" data-testid="checkout-stock-banner">
                        <div>
                            <p><b>Some items are not available in the quantity you chose</b></p>
                            @foreach ($summary['stock_messages'] as $stockMessage)
                                <p>{{ $stockMessage }}</p>
                            @endforeach
                            <p><b>{{ \App\Services\CartAvailabilityService::HINT }}.</b> <a href="{{ route('storefront.cart') }}">Go to basket</a></p>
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
                                    <p>Where should we drop your harvest?</p>
                                </div>
                            </div>

                            @if ($addresses->isEmpty())
                                <div class="no-address" data-testid="checkout-no-address">
                                    <h3>No delivery address yet</h3>
                                    <p>Add an address to continue. Your basket stays as it is.</p>
                                    <a class="btn btn-primary" href="{{ route('storefront.address') }}">Add Address</a>
                                </div>
                            @else
                                <div class="address-grid" data-testid="checkout-address">
                                    @foreach ($addresses as $address)
                                        @php $isSelectedAddress = (int) $customerAddressId === (int) $address->id; @endphp
                                        <label class="address-choice{{ $isSelectedAddress ? ' is-selected' : '' }}" wire:key="checkout-address-{{ $address->id }}">
                                            <input
                                                type="radio"
                                                name="customerAddressId"
                                                value="{{ $address->id }}"
                                                wire:model.live="customerAddressId"
                                                class="sr-only"
                                            >
                                            <div class="address-choice__body">
                                                <div class="address-choice__top">
                                                    <b>{{ $address->recipient_name }}</b>
                                                    <div class="chips">
                                                        @if ($address->is_default)
                                                            <span class="chip chip--solid">Default</span>
                                                        @endif
                                                        @if (filled($address->label ?? null))
                                                            <span class="chip">{{ $address->label }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                                <p class="address-choice__phone">{{ $address->recipient_mobile }}</p>
                                                <p class="address-choice__lines">
                                                    {{ $address->address_line_1 }}@if ($address->address_line_2), {{ $address->address_line_2 }}@endif
                                                    <br>{{ $address->area }}, {{ $address->city }} – {{ $address->pincode }}
                                                </p>
                                            </div>
                                            <span class="radio-dot" aria-hidden="true"></span>
                                        </label>
                                    @endforeach
                                    <a class="address-add-card" href="{{ route('storefront.address') }}" data-testid="checkout-add-address">
                                        <x-storefront.icon name="plus" class="icon-5" />
                                        <b>Add new address</b>
                                        <span>Save another delivery location</span>
                                    </a>
                                </div>
                                @error('customerAddressId') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                            @endif
                        </section>

                        <section class="plain-card" aria-label="Delivery Details">
                            <div class="step-head">
                                <span class="step-num" aria-hidden="true">2</span>
                                <div>
                                    <h2>Delivery Details</h2>
                                    <p>Choose a harvest window that suits your kitchen</p>
                                </div>
                            </div>

                            <p class="group-label">Delivery Date</p>
                            <div class="date-grid" role="group" aria-label="Delivery Date">
                                @foreach ($dates as $date)
                                    <button
                                        type="button"
                                        wire:key="checkout-date-{{ $date['iso'] }}"
                                        wire:click="$set('scheduledDeliveryDate', '{{ $date['iso'] }}')"
                                        class="date-btn{{ $scheduledDeliveryDate === $date['iso'] ? ' is-active' : '' }}"
                                        aria-pressed="{{ $scheduledDeliveryDate === $date['iso'] ? 'true' : 'false' }}"
                                        data-testid="checkout-date-{{ $date['iso'] }}"
                                    >
                                        <span class="date-btn__row">
                                            <b>{{ $date['label'] }}</b>
                                            @if ($scheduledDeliveryDate === $date['iso'])
                                                <x-storefront.icon name="check" class="icon-3" />
                                            @endif
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                            @error('scheduledDeliveryDate') <p class="field-error" role="alert">{{ $message }}</p> @enderror

                            <p class="group-label">Available Time Slots</p>
                            @if ($availableDeliverySlots === [])
                                <p class="review-hint" data-testid="checkout-slots-empty" role="status">
                                    No delivery time slots are available for the selected address and date. Please choose another date or update your address.
                                </p>
                            @else
                                <div class="slot-grid" role="radiogroup" aria-label="Available Time Slots" data-testid="checkout-slots">
                                    @foreach ($availableDeliverySlots as $slotOption)
                                        <button
                                            type="button"
                                            wire:key="checkout-slot-{{ $slotOption['value'] }}"
                                            wire:click="selectDeliverySlot('{{ $slotOption['value'] }}')"
                                            class="slot-btn{{ $deliverySlot === $slotOption['value'] ? ' is-active' : '' }}"
                                            role="radio"
                                            aria-checked="{{ $deliverySlot === $slotOption['value'] ? 'true' : 'false' }}"
                                            data-testid="checkout-slot-{{ $slotOption['value'] }}"
                                        >
                                            <span class="slot-btn__text">
                                                <b>{{ $slotOption['label'] }}</b>
                                                <small>{{ $slotOption['window'] }}</small>
                                            </span>
                                            <span class="slot-check" aria-hidden="true">
                                                @if ($deliverySlot === $slotOption['value'])
                                                    <x-storefront.icon name="check" class="icon-3" />
                                                @endif
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                                @if ($deliveryConfigured)
                                    <p class="review-hint" data-testid="checkout-delivery-fee-note">
                                        Delivery fee: <b>{{ $deliveryPaise > 0 ? $formatPaise($deliveryPaise) : 'Free' }}</b>
                                    </p>
                                @endif
                            @endif
                            @error('deliverySlot') <p class="field-error" role="alert">{{ $message }}</p> @enderror

                            <label class="group-label" for="instructions">Delivery Instructions <span>(Optional)</span></label>
                            <textarea
                                id="instructions"
                                rows="2"
                                maxlength="500"
                                wire:model="deliveryInstructions"
                                placeholder="e.g. Leave the basket with the security guard or ring the bell once."
                                data-testid="checkout-instructions"
                            ></textarea>
                            @error('delivery_instructions') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                            @error('deliveryInstructions') <p class="field-error" role="alert">{{ $message }}</p> @enderror

                            @if ($storefrontCouponsEnabled)
                                <p class="group-label">Coupon</p>
                                <div class="coupon-box" data-testid="checkout-coupon">
                                    @if ($availableAutomaticOffers !== [])
                                        <div class="coupon-offers" data-testid="checkout-coupon-offers">
                                            @foreach ($availableAutomaticOffers as $offer)
                                                @php
                                                    $offerApplied = $appliedCouponCode !== ''
                                                        && strtoupper($appliedCouponCode) === strtoupper($offer['code']);
                                                @endphp
                                                {{-- Applied offer is shown once in the coupon-applied block below. --}}
                                                @continue($offerApplied)
                                                @php $offerEligible = (bool) ($offer['is_eligible'] ?? true); @endphp
                                                <div
                                                    class="coupon-offer {{ $offerEligible ? '' : 'is-ineligible' }}"
                                                    wire:key="checkout-offer-{{ $offer['code'] }}"
                                                    data-testid="checkout-coupon-offer-{{ $offer['code'] }}"
                                                >
                                                    <div class="coupon-offer__body">
                                                        <div class="coupon-offer__head">
                                                            <b>{{ $offer['title'] }}</b>
                                                            <code class="coupon-code-chip">{{ $offer['code'] }}</code>
                                                        </div>
                                                        <p class="coupon-offer__save">Save {{ $formatPaise((int) $offer['benefit_paise']) }}</p>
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
                                                                @disabled($awaitingGateway)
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
                                        <label class="sr-only" for="coupon-code">Coupon code</label>
                                        <input
                                            id="coupon-code"
                                            type="text"
                                            maxlength="32"
                                            autocomplete="off"
                                            placeholder="Enter coupon code"
                                            wire:model="couponCodeInput"
                                            data-testid="checkout-coupon-input"
                                            @disabled($awaitingGateway)
                                        />
                                        <button
                                            type="button"
                                            class="btn btn-outline coupon-action-btn"
                                            wire:click="applyCoupon"
                                            wire:loading.attr="disabled"
                                            wire:target="applyCoupon"
                                            data-testid="checkout-coupon-apply"
                                            @disabled($awaitingGateway)
                                        >
                                            <span class="btn-label" wire:loading.remove wire:target="applyCoupon">Apply</span>
                                            <span class="btn-loading" wire:loading.inline-flex wire:target="applyCoupon">
                                                <span class="btn-spinner" aria-hidden="true"></span>
                                                Applying…
                                            </span>
                                        </button>
                                    </div>

                                    @if ($appliedCoupon !== null && $couponDiscountPaise > 0)
                                        <div class="coupon-applied" data-testid="checkout-coupon-applied">
                                            <div>
                                                <b>{{ $appliedCoupon->title ?: $appliedCoupon->code }}</b>
                                                <span data-testid="checkout-coupon-applied-detail">
                                                    Saving {{ $formatPaise($couponDiscountPaise) }}
                                                    @if ($appliedRateBps)
                                                        · {{ rtrim(rtrim(number_format($appliedRateBps / 100, 2, '.', ''), '0'), '.') }}%
                                                        {{ ($appliedRateMode ?? '') === 'alternate' ? 'alternate rate' : 'on eligible products' }}
                                                    @endif
                                                </span>
                                            </div>
                                            <button
                                                type="button"
                                                class="btn btn-outline"
                                                wire:click="removeCoupon"
                                                data-testid="checkout-coupon-remove"
                                                @disabled($awaitingGateway)
                                            >
                                                Remove
                                            </button>
                                        </div>
                                    @endif

                                    @error('couponCodeInput') <p class="field-error" role="alert" data-testid="checkout-coupon-error">{{ $message }}</p> @enderror
                                    @error('coupon') <p class="field-error" role="alert" data-testid="checkout-coupon-error">{{ $message }}</p> @enderror
                                    @if ($couponMessage !== '')
                                        <p class="review-hint" role="status" data-testid="checkout-coupon-message">{{ $couponMessage }}</p>
                                    @elseif (! empty($couponApplicationMessage))
                                        <p class="review-hint" role="status" data-testid="checkout-coupon-message">{{ $couponApplicationMessage }}</p>
                                    @endif
                                </div>
                            @endif

                            <p class="group-label">Payment</p>
                            <div class="slot-grid slot-grid--3" role="radiogroup" aria-label="Payment method">
                                @foreach ($paymentMethods as $value => $label)
                                    <label class="slot-btn{{ $paymentMethod === $value ? ' is-active' : '' }}" wire:key="checkout-pay-{{ $value }}">
                                        <input class="sr-only" type="radio" name="paymentMethod" value="{{ $value }}" wire:model.live="paymentMethod" data-testid="checkout-pay-{{ $value }}">
                                        <span class="slot-btn__lead">
                                            <span class="slot-btn__icon" aria-hidden="true">
                                                @if ($value === 'upi')
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="2" width="10" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                                                @elseif ($value === 'card')
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                                                @else
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="22" x2="21" y2="22"/><line x1="6" y1="18" x2="6" y2="11"/><line x1="10" y1="18" x2="10" y2="11"/><line x1="14" y1="18" x2="14" y2="11"/><line x1="18" y1="18" x2="18" y2="11"/><polygon points="12 2 20 7 4 7"/></svg>
                                                @endif
                                            </span>
                                            <span class="slot-btn__text"><b>{{ $label }}</b></span>
                                        </span>
                                        <span class="slot-check" aria-hidden="true">
                                            @if ($paymentMethod === $value)
                                                <x-storefront.icon name="check" class="icon-3" />
                                            @endif
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('paymentMethod') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                            @error('payment') <p class="submit-error" role="alert">{{ $message }}</p> @enderror
                            @error('cart') <p class="submit-error" role="alert">{{ $message }}</p> @enderror
                            @error('customerAddressId') <p class="submit-error" role="alert">{{ $message }}</p> @enderror
                            @error('deliverySlot') <p class="submit-error" role="alert">{{ $message }}</p> @enderror
                            @error('scheduledDeliveryDate') <p class="submit-error" role="alert">{{ $message }}</p> @enderror
                            @if ($paymentMessage !== '')
                                <p class="submit-error" role="status" data-testid="checkout-payment-message">{{ $paymentMessage }}</p>
                            @endif
                        </section>
                    </div>

                    @php
                        $sfReviewTotalCount = count($lines) + count($basketLines) + count($giftClaims);
                        $sfReviewHasToggle = $sfReviewTotalCount > 5;
                        $sfReviewIdx = 0;
                    @endphp
                    <aside class="summary-card" aria-label="Order Review">
                        <div class="review-head">
                            <span class="step-num" aria-hidden="true">3</span>
                            <h2>Order Review</h2>
                        </div>
                        <ul class="review-lines review-lines--compact" data-review-list>
                            @foreach ($lines as $line)
                                @php $isExtra = $sfReviewHasToggle && $sfReviewIdx >= 4; $sfReviewIdx++; @endphp
                                <li wire:key="checkout-line-{{ $line['id'] }}" @if ($isExtra) hidden data-review-extra @endif>
                                    <span class="review-line__thumb{{ empty($line['image_url']) ? ' is-placeholder' : '' }}">
                                        @if (! empty($line['image_url']))
                                            <img src="{{ $line['image_url'] }}" alt="{{ $line['name'] }}" width="40" height="40">
                                        @else
                                            <x-storefront.icon name="shopping-basket" class="icon-4" />
                                        @endif
                                    </span>
                                    <div class="review-line__copy">
                                        <b>{{ $line['name'] }}</b>
                                        <span>{{ $line['quantity'] }} × {{ $line['package_label'] }}</span>
                                        @if (! empty($line['stock_label']))
                                            <span
                                                class="review-line__stock {{ ($line['stock_status'] ?? 'ok') === 'ok' ? 'is-ok' : 'is-bad' }}"
                                                data-testid="checkout-line-stock-{{ $line['id'] }}"
                                                data-stock-status="{{ $line['stock_status'] ?? '' }}"
                                            >{{ $line['stock_label'] }}</span>
                                        @endif
                                    </div>
                                    <strong>{{ $formatPaise((int) ($line['line_total_paise'] ?? 0)) }}</strong>
                                </li>
                            @endforeach
                            @foreach ($basketLines as $basketLine)
                                @php $isExtra = $sfReviewHasToggle && $sfReviewIdx >= 4; $sfReviewIdx++; @endphp
                                <li wire:key="checkout-basket-{{ $basketLine['id'] }}" @if ($isExtra) hidden data-review-extra @endif>
                                    <span class="review-line__thumb{{ empty($basketLine['image_url']) ? ' is-placeholder' : '' }}">
                                        @if (! empty($basketLine['image_url']))
                                            <img src="{{ $basketLine['image_url'] }}" alt="{{ $basketLine['name'] }}" width="40" height="40">
                                        @else
                                            <x-storefront.icon name="shopping-basket" class="icon-4" />
                                        @endif
                                    </span>
                                    <div class="review-line__copy">
                                        <b>{{ $basketLine['name'] }}</b>
                                        <span>{{ $basketLine['quantity'] }} × basket</span>
                                    </div>
                                    <strong>{{ $formatPaise((int) ($basketLine['line_total_paise'] ?? 0)) }}</strong>
                                </li>
                            @endforeach
                            @foreach ($giftClaims as $gift)
                                @php $isExtra = $sfReviewHasToggle && $sfReviewIdx >= 4; $sfReviewIdx++; @endphp
                                <li wire:key="checkout-gift-{{ $gift['id'] }}" @if ($isExtra) hidden data-review-extra @endif>
                                    <span class="review-line__thumb is-gift">
                                        <x-storefront.icon name="gift" class="icon-4" />
                                    </span>
                                    <div class="review-line__copy">
                                        <b>{{ $gift['display_name'] }}</b>
                                        <span>Free gift</span>
                                    </div>
                                    <strong>FREE</strong>
                                </li>
                            @endforeach
                        </ul>
                        @if ($sfReviewHasToggle)
                            <button
                                type="button"
                                class="review-toggle"
                                data-review-toggle
                                data-total-count="{{ $sfReviewTotalCount }}"
                                aria-expanded="false"
                                wire:ignore
                            >
                                Show all {{ $sfReviewTotalCount }} items
                            </button>
                        @endif
                        <dl class="totals">
                            <div><dt>Item Subtotal</dt><dd data-testid="checkout-subtotal">{{ $formatPaise($merchandisePaise) }}</dd></div>
                            @if ($dealDiscountPaise > 0)
                                <div class="is-good">
                                    <dt>Deal of the Day</dt>
                                    <dd data-testid="checkout-deal-discount">−{{ $formatPaise($dealDiscountPaise) }}</dd>
                                </div>
                            @endif
                            @if ($couponDiscountPaise > 0)
                                <div class="is-good">
                                    <dt>Coupon Discount</dt>
                                    <dd data-testid="checkout-coupon-discount">−{{ $formatPaise($couponDiscountPaise) }}</dd>
                                </div>
                            @endif
                            <div>
                                <dt>Delivery Fee</dt>
                                <dd>{{ $deliveryConfigured ? $formatPaise($deliveryPaise) : 'Pending' }}</dd>
                            </div>
                            <div class="totals__grand">
                                <dt>Grand Total</dt>
                                <dd data-testid="checkout-grand-total">{{ $formatPaise($payablePaise) }}</dd>
                            </div>
                            @if ($walletAppliedPaise > 0)
                                <div class="is-good">
                                    <dt>Wallet</dt>
                                    <dd data-testid="checkout-wallet-applied">−{{ $formatPaise($walletAppliedPaise) }}</dd>
                                </div>
                                <div class="totals__grand">
                                    <dt>To Pay</dt>
                                    <dd data-testid="checkout-to-pay">{{ $formatPaise($payableAfterWalletPaise) }}</dd>
                                </div>
                            @endif
                        </dl>

                        @if ($walletSummary !== null)
                            <x-wallet-checkout-row :summary="$walletSummary" :disabled="$awaitingGateway" />
                        @endif
                        @error('wallet')
                            <p class="submit-error" role="alert" data-testid="checkout-wallet-error">{{ $message }}</p>
                        @enderror

                        <x-referral-checkout-box :state="$referralState" :message="$referralMessage" />

                        <x-cashback-hint :hint="$cashbackHint" />

                        @if ($belowMinimum)
                            <div class="min-note" role="status" data-testid="checkout-minimum">
                                <div>
                                    <p><b>Minimum order value is {{ $formatPaise($minimumPaise) }}</b></p>
                                    <p>
                                        After discounts, add {{ $formatPaise($remainingToMinimumPaise) }} more in produce.
                                        Delivery and free gifts are not counted toward the minimum.
                                    </p>
                                </div>
                            </div>
                        @endif

                        @if ($summary['has_stock_issue'] ?? false)
                            <p class="submit-error" role="alert" data-testid="checkout-stock-hint">{{ \App\Services\CartAvailabilityService::HINT }}</p>
                        @endif

                        @if ($awaitingGateway)
                            <p class="review-hint" data-testid="checkout-razorpay-ready">
                                Razorpay Checkout should open for {{ $checkoutAttemptReference !== '' ? $checkoutAttemptReference : 'your payment' }}. If it does not, use the button below. No order is created until payment is verified on the server.
                            </p>
                        @endif
                        <button
                            type="button"
                            class="place-btn"
                            wire:click="placeOrder"
                            wire:loading.attr="disabled"
                            data-testid="{{ $awaitingGateway ? 'checkout-razorpay-open' : 'checkout-place' }}"
                            @disabled($belowMinimum || $addresses->isEmpty() || ! $deliveryConfigured || $availableDeliverySlots === [] || $hasStockIssue)
                        >
                            <span class="btn-label" wire:loading.remove wire:target="placeOrder">
                                <x-storefront.icon name="lock" class="icon-4" />
                                <span>{{ $awaitingGateway ? 'Pay with Razorpay' : ($walletAppliedPaise > 0 && $payableAfterWalletPaise === 0 ? 'Place Order with Wallet' : 'Place Order & Pay') }}</span>
                            </span>
                            <span class="btn-loading" wire:loading.inline-flex wire:target="placeOrder">
                                <span class="btn-spinner" aria-hidden="true"></span>
                                <span>Starting payment…</span>
                            </span>
                        </button>
                        <p class="terms-note">Pay with UPI, card, or netbanking via Razorpay’s secure Checkout.</p>
                        <a class="continue-link" href="{{ route('storefront.cart') }}">Back to Basket</a>
                    </aside>
                </div>

                <div class="checkout-mobile-bar" data-testid="checkout-mobile-bar">
                    <div>
                        <span>Total</span>
                        <b>{{ $formatPaise($walletAppliedPaise > 0 ? $payableAfterWalletPaise : $payablePaise) }}</b>
                    </div>
                    <button
                        type="button"
                        class="place-btn"
                        wire:click="placeOrder"
                        wire:loading.attr="disabled"
                        @disabled($belowMinimum || $addresses->isEmpty() || ! $deliveryConfigured || $availableDeliverySlots === [] || $hasStockIssue)
                    >
                        <span class="btn-label" wire:loading.remove wire:target="placeOrder">
                            <x-storefront.icon name="lock" class="icon-4" />
                            <span>{{ $awaitingGateway ? 'Pay with Razorpay' : 'Place Order & Pay' }}</span>
                        </span>
                        <span class="btn-loading" wire:loading.inline-flex wire:target="placeOrder">
                            <span class="btn-spinner" aria-hidden="true"></span>
                            <span>Starting…</span>
                        </span>
                    </button>
                </div>
            @endif
        </div>
    </main>
</div>

@script
<script>
    let pendingRazorpayOptions = null;
    let razorpayOpening = false;

    const loadRazorpay = () => new Promise((resolve, reject) => {
        if (window.Razorpay) {
            resolve(window.Razorpay);
            return;
        }

        const existing = document.querySelector('script[data-razorpay-checkout]');
        if (existing) {
            if (existing.dataset.loaded === '1' && window.Razorpay) {
                resolve(window.Razorpay);
                return;
            }
            if (existing.dataset.failed === '1') {
                reject(new Error('Unable to load Razorpay Checkout.'));
                return;
            }

            const timer = window.setTimeout(() => reject(new Error('Timed out loading Razorpay Checkout.')), 12000);
            existing.addEventListener('load', () => {
                window.clearTimeout(timer);
                existing.dataset.loaded = '1';
                resolve(window.Razorpay);
            }, { once: true });
            existing.addEventListener('error', () => {
                window.clearTimeout(timer);
                existing.dataset.failed = '1';
                reject(new Error('Unable to load Razorpay Checkout.'));
            }, { once: true });
            return;
        }

        const script = document.createElement('script');
        script.src = 'https://checkout.razorpay.com/v1/checkout.js';
        script.async = true;
        script.dataset.razorpayCheckout = '1';
        const timer = window.setTimeout(() => {
            script.dataset.failed = '1';
            reject(new Error('Timed out loading Razorpay Checkout.'));
        }, 12000);
        script.onload = () => {
            window.clearTimeout(timer);
            script.dataset.loaded = '1';
            resolve(window.Razorpay);
        };
        script.onerror = () => {
            window.clearTimeout(timer);
            script.dataset.failed = '1';
            reject(new Error('Unable to load Razorpay Checkout.'));
        };
        document.body.appendChild(script);
    });

    const openCheckout = async (payload) => {
        if (! payload || ! payload.keyId || ! payload.orderId) {
            $wire.set('paymentMessage', 'Unable to start Razorpay Checkout. Missing payment details.');
            return;
        }

        pendingRazorpayOptions = payload;
        if (razorpayOpening) {
            return;
        }

        razorpayOpening = true;
        try {
            const RazorpayCtor = await loadRazorpay();
            const method = payload.method || 'upi';
            const rzp = new RazorpayCtor({
                key: payload.keyId,
                amount: payload.amount,
                currency: payload.currency || 'INR',
                name: @js(brand()->name()),
                description: 'Payment ' + (payload.orderCode || ''),
                image: '{{ asset('assets/logo-wbg.png') }}',
                order_id: payload.orderId,
                prefill: {
                    name: payload.name || '',
                    email: payload.email || '',
                    contact: payload.contact || '',
                    method: method,
                },
                theme: {
                    color: '#12754a',
                },
                modal: {
                    ondismiss: function () {
                        razorpayOpening = false;
                        $wire.paymentDismissed();
                    },
                },
                handler: function (response) {
                    razorpayOpening = false;
                    $wire.confirmRazorpayPayment(
                        response.razorpay_payment_id,
                        response.razorpay_signature,
                    );
                },
            });
            rzp.open();
        } catch (error) {
            razorpayOpening = false;
            console.error(error);
            $wire.set('paymentMessage', 'Unable to open Razorpay Checkout. Please refresh and try again.');
        }
    };

    window.naatiOpenRazorpayCheckout = (payload) => {
        if (payload) {
            openCheckout(payload);
            return;
        }

        if (pendingRazorpayOptions) {
            openCheckout(pendingRazorpayOptions);
        }
    };

    document.addEventListener('click', (event) => {
        const toggle = event.target.closest('[data-review-toggle]');
        if (! toggle) {
            return;
        }
        const card = toggle.closest('.summary-card');
        if (! card) {
            return;
        }
        const expanded = toggle.getAttribute('aria-expanded') === 'true';
        const nextExpanded = ! expanded;
        card.querySelectorAll('[data-review-extra]').forEach((row) => {
            row.hidden = ! nextExpanded;
        });
        toggle.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
        const total = toggle.getAttribute('data-total-count') || '';
        toggle.textContent = nextExpanded ? 'Show less' : `Show all ${total} items`;
    });
</script>
@endscript
