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
                $formatPaise = static function (int $paise): string {
                    $rupees = $paise / 100;

                    return '₹'.number_format($rupees, fmod($rupees, 1.0) === 0.0 ? 0 : 2);
                };
            @endphp

            @if (! $hasLines)
                <section class="empty" data-testid="checkout-empty">
                    <h2>Your basket is empty</h2>
                    <p>Add farm-fresh vegetables to your basket before proceeding to checkout.</p>
                    <div class="empty__actions">
                        <a class="btn btn-primary" href="{{ route('storefront.home') }}">Browse Fresh Produce</a>
                        <a class="btn btn-outline" href="{{ route('storefront.cart') }}">View Basket</a>
                    </div>
                </section>
            @else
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
                                <div data-testid="checkout-address">
                                    @foreach ($addresses as $address)
                                        <label class="address-choice" wire:key="checkout-address-{{ $address->id }}">
                                            <input
                                                type="radio"
                                                name="customerAddressId"
                                                value="{{ $address->id }}"
                                                wire:model.live="customerAddressId"
                                            >
                                            <span>
                                                <b>{{ $address->recipient_name }}</b>
                                                • {{ $address->recipient_mobile }}
                                                <br>
                                                {{ $address->address_line_1 }}
                                                @if ($address->address_line_2)
                                                    , {{ $address->address_line_2 }}
                                                @endif
                                                <br>
                                                {{ $address->area }}, {{ $address->city }} – {{ $address->pincode }}
                                            </span>
                                        </label>
                                    @endforeach
                                    @error('customerAddressId') <p class="field-error" role="alert">{{ $message }}</p> @enderror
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
                                        <b>{{ $date['label'] }}</b>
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
                                            <span class="radio-dot" aria-hidden="true"></span>
                                        </button>
                                    @endforeach
                                </div>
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
                                                <div
                                                    class="coupon-offer{{ $offerApplied ? ' is-applied' : '' }}"
                                                    wire:key="checkout-offer-{{ $offer['code'] }}"
                                                    data-testid="checkout-coupon-offer-{{ $offer['code'] }}"
                                                >
                                                    <div>
                                                        <b>{{ $offer['title'] }}</b>
                                                        <span>Save {{ $formatPaise((int) $offer['benefit_paise']) }}</span>
                                                        @if (filled($offer['description'] ?? null))
                                                            <span>{{ $offer['description'] }}</span>
                                                        @endif
                                                    </div>
                                                    @if ($offerApplied)
                                                        <button
                                                            type="button"
                                                            class="btn btn-outline"
                                                            wire:click="removeCoupon"
                                                            data-testid="checkout-coupon-offer-remove-{{ $offer['code'] }}"
                                                            @disabled($awaitingGateway)
                                                        >
                                                            Remove
                                                        </button>
                                                    @else
                                                        <button
                                                            type="button"
                                                            class="btn btn-outline"
                                                            wire:click="useAutomaticOffer('{{ $offer['code'] }}')"
                                                            wire:loading.attr="disabled"
                                                            wire:target="useAutomaticOffer"
                                                            data-testid="checkout-coupon-offer-use-{{ $offer['code'] }}"
                                                            @disabled($awaitingGateway)
                                                        >
                                                            <span wire:loading.remove wire:target="useAutomaticOffer">Use</span>
                                                            <span wire:loading wire:target="useAutomaticOffer">Applying…</span>
                                                        </button>
                                                    @endif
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
                                            class="btn btn-outline"
                                            wire:click="applyCoupon"
                                            wire:loading.attr="disabled"
                                            wire:target="applyCoupon"
                                            data-testid="checkout-coupon-apply"
                                            @disabled($awaitingGateway)
                                        >
                                            <span wire:loading.remove wire:target="applyCoupon">Apply</span>
                                            <span wire:loading wire:target="applyCoupon">Checking…</span>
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
                                    @if ($couponMessage !== '')
                                        <p class="review-hint" role="status" data-testid="checkout-coupon-message">{{ $couponMessage }}</p>
                                    @elseif (! empty($couponApplicationMessage))
                                        <p class="review-hint" role="status" data-testid="checkout-coupon-message">{{ $couponApplicationMessage }}</p>
                                    @endif
                                </div>
                            @endif

                            <p class="group-label">Payment</p>
                            <div class="slot-grid" role="radiogroup" aria-label="Payment method">
                                @foreach ($paymentMethods as $value => $label)
                                    <label class="slot-btn{{ $paymentMethod === $value ? ' is-active' : '' }}" wire:key="checkout-pay-{{ $value }}">
                                        <input class="sr-only" type="radio" name="paymentMethod" value="{{ $value }}" wire:model.live="paymentMethod" data-testid="checkout-pay-{{ $value }}">
                                        <span class="slot-btn__text"><b>{{ $label }}</b></span>
                                        <span class="radio-dot" aria-hidden="true"></span>
                                    </label>
                                @endforeach
                            </div>
                            @error('paymentMethod') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                            @error('payment') <p class="submit-error" role="alert">{{ $message }}</p> @enderror
                            @error('cart') <p class="submit-error" role="alert">{{ $message }}</p> @enderror
                            @if ($paymentMessage !== '')
                                <p class="submit-error" role="status" data-testid="checkout-payment-message">{{ $paymentMessage }}</p>
                            @endif
                        </section>
                    </div>

                    <aside class="summary-card" aria-label="Order Review">
                        <div class="review-head">
                            <span class="step-num" aria-hidden="true">3</span>
                            <h2>Order Review</h2>
                        </div>
                        <ul class="review-lines">
                            @foreach ($lines as $line)
                                <li wire:key="checkout-line-{{ $line['id'] }}">
                                    <div>
                                        <b>{{ $line['name'] }}</b>
                                        <span>{{ $line['quantity'] }} × {{ $line['package_label'] }}</span>
                                    </div>
                                    <strong>{{ $formatPaise((int) ($line['line_total_paise'] ?? 0)) }}</strong>
                                </li>
                            @endforeach
                            @foreach ($basketLines as $basketLine)
                                <li wire:key="checkout-basket-{{ $basketLine['id'] }}">
                                    <div>
                                        <b>{{ $basketLine['name'] }}</b>
                                        <span>{{ $basketLine['quantity'] }} × basket</span>
                                    </div>
                                    <strong>{{ $formatPaise((int) ($basketLine['line_total_paise'] ?? 0)) }}</strong>
                                </li>
                            @endforeach
                            @foreach ($giftClaims as $gift)
                                <li wire:key="checkout-gift-{{ $gift['id'] }}">
                                    <div>
                                        <b>{{ $gift['display_name'] }}</b>
                                        <span>Free gift</span>
                                    </div>
                                    <strong>FREE</strong>
                                </li>
                            @endforeach
                        </ul>
                        <dl class="totals">
                            <div><dt>Item Subtotal</dt><dd data-testid="checkout-subtotal">{{ $formatPaise($merchandisePaise) }}</dd></div>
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
                        </dl>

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

                        @if ($awaitingGateway)
                            <p class="review-hint" data-testid="checkout-razorpay-ready">
                                Razorpay Checkout should open for {{ $placedOrderCode }}. If it does not, use the button below. Payment is confirmed only after server-side signature verification.
                            </p>
                        @endif
                        <button
                            type="button"
                            class="place-btn"
                            wire:click="placeOrder"
                            wire:loading.attr="disabled"
                            data-testid="{{ $awaitingGateway ? 'checkout-razorpay-open' : 'checkout-place' }}"
                            @disabled($belowMinimum || $addresses->isEmpty() || ! $deliveryConfigured || $availableDeliverySlots === [])
                        >
                            <span wire:loading.remove wire:target="placeOrder">
                                {{ $awaitingGateway ? 'Pay with Razorpay' : 'Place Order & Pay' }}
                            </span>
                            <span wire:loading wire:target="placeOrder">Starting payment…</span>
                        </button>
                        <p class="terms-note">Pay with UPI, card, or netbanking via Razorpay’s secure Checkout.</p>
                        <a class="continue-link" href="{{ route('storefront.cart') }}">Back to Basket</a>
                    </aside>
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
            existing.addEventListener('load', () => resolve(window.Razorpay), { once: true });
            existing.addEventListener('error', reject, { once: true });
            return;
        }

        const script = document.createElement('script');
        script.src = 'https://checkout.razorpay.com/v1/checkout.js';
        script.async = true;
        script.dataset.razorpayCheckout = '1';
        script.onload = () => resolve(window.Razorpay);
        script.onerror = () => reject(new Error('Unable to load Razorpay Checkout.'));
        document.body.appendChild(script);
    });

    const openCheckout = async (payload) => {
        if (! payload || ! payload.keyId || ! payload.orderId) {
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
                description: 'Order ' + (payload.orderCode || ''),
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
</script>
@endscript
