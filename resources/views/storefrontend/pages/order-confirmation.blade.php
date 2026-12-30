<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="confirmation-main">
        <div class="wrap page-pad confirm-wrap">
            @if ($order === null)
                <section class="empty">
                    <h2>Order not found</h2>
                    <p>Open the confirmation link from your checkout, or review your orders.</p>
                    <a class="btn btn-primary" href="{{ route('storefront.orders') }}">My Orders</a>
                </section>
            @else
                @php
                    $address = $order->delivery_address_snapshot ?? [];
                    $firstName = \Illuminate\Support\Str::before(trim((string) ($address['recipient_name'] ?? auth()->user()?->name ?? 'there')), ' ');
                    $formatPaise = static function (int $paise): string {
                        $rupees = $paise / 100;

                        return '₹'.number_format($rupees, fmod($rupees, 1.0) === 0.0 ? 0 : 2);
                    };
                    $confirmed = $order->order_status->value === 'confirmed';
                    $paidPending = ! $confirmed && $order->payment_status->value === 'paid';
                    $paymentMethodLabel = \App\Livewire\Storefront\Orders::paymentMethodLabel($order);
                @endphp

                <section class="confirm-hero" aria-labelledby="confirm-heading">
                    <div class="confirm-hero__circle" aria-hidden="true">
                        <svg viewBox="0 0 52 52" fill="none">
                            <path class="confirm-hero__check" d="M14 27 L22 35 L38 18" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </div>
                    <h1 id="confirm-heading" class="display-title">Thank you, {{ $firstName }}!</h1>
                    <p class="confirm-hero__sub">Your order is placed.</p>
                    <div class="confirm-code-row">
                        <span class="confirm-code-chip" data-testid="confirmation-code">{{ $order->order_code }}</span>
                        <button
                            type="button"
                            class="confirm-copy-btn"
                            data-copy-order="{{ $order->order_code }}"
                            onclick="(function(btn){ const code = btn.getAttribute('data-copy-order'); if (navigator.clipboard) { navigator.clipboard.writeText(code).catch(()=>{}); } const orig = btn.textContent; btn.textContent = 'Copied'; setTimeout(() => { btn.textContent = orig; }, 2000); })(this)"
                        >
                            Copy
                        </button>
                    </div>
                </section>

                @if ($cashbackPopupPaise > 0)
                    <x-cashback-popup
                        :reference="$order->order_code"
                        :amount-paise="$cashbackPopupPaise"
                        :wallet-url="route('storefront.wallet')"
                    />
                @endif

                @if ($referralNotice !== null)
                    <div class="referral-box" role="status" data-testid="confirmation-referral"><p>{{ $referralNotice }}</p></div>
                @endif

                <div
                    class="confirm-banner {{ $confirmed ? 'is-confirmed' : ($paidPending ? 'is-pending' : 'is-neutral') }}"
                    role="status"
                    data-testid="confirmation-status"
                >
                    @if ($confirmed)
                        <x-storefront.icon name="check" class="icon-5" />
                        <span>Your order is confirmed and stock has been reserved.</span>
                    @elseif ($paidPending)
                        <x-storefront.icon name="clock" class="icon-5" />
                        <span>Payment received. We are finishing your stock reservation and will confirm your order shortly.</span>
                    @else
                        <x-storefront.icon name="info" class="icon-5" />
                        <span>Payment status: {{ $order->payment_status->label() }}. Order status: {{ $order->order_status->label() }}.</span>
                    @endif
                </div>

                <div class="confirm-summary-grid">
                    <article class="confirm-mini-card">
                        <div class="confirm-mini-card__head">
                            <x-storefront.icon name="calendar" class="icon-4" />
                            <span>Delivery</span>
                        </div>
                        <b data-testid="confirmation-delivery">
                            {{ $order->scheduled_delivery_date?->timezone('Asia/Kolkata')->format('d M Y') ?? 'Unscheduled' }}
                        </b>
                        @if ($slotLabel)
                            <p>{{ $slotLabel }}</p>
                        @endif
                    </article>

                    <article class="confirm-mini-card">
                        <div class="confirm-mini-card__head">
                            <x-storefront.icon name="wallet" class="icon-4" />
                            <span>Payment</span>
                        </div>
                        <b data-testid="confirmation-payment">
                            {{ $order->is_subscription ? 'Subscription' : $order->payment_status->label() }}@if (! $order->is_subscription && $paymentMethodLabel) • {{ $paymentMethodLabel }}@endif
                        </b>
                        <p>{{ $order->is_subscription ? 'Included in your plan' : $formatPaise((int) $order->payable_amount_paise).' paid' }}</p>
                    </article>

                    <article class="confirm-mini-card" data-testid="confirmation-address">
                        <div class="confirm-mini-card__head">
                            <x-storefront.icon name="map-pin" class="icon-4" />
                            <span>Delivering to</span>
                        </div>
                        <b>{{ $address['recipient_name'] ?? 'Recipient' }}@if (! empty($address['phone'])) • {{ $address['phone'] }}@endif</b>
                        <p>
                            {{ $address['address_line_1'] ?? '' }}
                            @if (! empty($address['area_name']) || ! empty($address['city_name']))
                                <br>{{ $address['area_name'] ?? '' }}@if (! empty($address['area_name']) && ! empty($address['city_name'])), @endif{{ $address['city_name'] ?? '' }} {{ $address['pincode'] ?? '' }}
                            @endif
                        </p>
                    </article>
                </div>

                <section class="plain-card confirm-items-card" aria-label="Order items and totals">
                    <h2 class="confirm-section-title">Order Summary</h2>
                    <ul class="confirm-items-list" data-testid="confirmation-items">
                        @foreach ($order->items as $item)
                            @php $img = \App\Livewire\Storefront\Orders::itemImageUrl($item, $catalogue); @endphp
                            <li wire:key="confirm-item-{{ $item->id }}">
                                <span class="confirm-item__thumb">
                                    <img src="{{ $img ?? asset('storefront/assets/images/hero-basket.jpg') }}" alt="{{ $item->product_name_snapshot }}" width="48" height="48">
                                </span>
                                <div class="confirm-item__copy">
                                    <b>{{ $item->product_name_snapshot }}</b>
                                    <span>{{ \App\Livewire\Storefront\Orders::packageLabel($item) }}</span>
                                </div>
                                @if ((int) $item->deal_discount_paise > 0)
                                    <strong data-testid="confirmation-item-deal-{{ $item->id }}">
                                        <s class="muted">{{ $formatPaise((int) $item->line_subtotal_paise) }}</s>
                                        {{ $formatPaise((int) $item->line_subtotal_paise - (int) $item->deal_discount_paise) }}
                                    </strong>
                                @else
                                    <strong>{{ $formatPaise((int) $item->line_subtotal_paise) }}</strong>
                                @endif
                            </li>
                        @endforeach
                    </ul>

                    <dl class="totals confirm-totals">
                        <div>
                            <dt>Subtotal</dt>
                            <dd data-testid="confirmation-subtotal">{{ $formatPaise((int) $order->subtotal_paise) }}</dd>
                        </div>
                        <div>
                            <dt>Delivery fee</dt>
                            <dd>{{ (int) $order->delivery_charge_paise === 0 ? 'Free' : $formatPaise((int) $order->delivery_charge_paise) }}</dd>
                        </div>
                        @if ((int) $order->deal_discount_paise > 0)
                            <div class="is-good" data-testid="confirmation-deal-discount">
                                <dt>Deal discount</dt>
                                <dd>−{{ $formatPaise((int) $order->deal_discount_paise) }}</dd>
                            </div>
                        @endif
                        @if ((int) $order->coupon_discount_paise > 0)
                            <div class="is-good" data-testid="confirmation-coupon-discount">
                                <dt>Discount</dt>
                                <dd>−{{ $formatPaise((int) $order->coupon_discount_paise) }}</dd>
                            </div>
                        @elseif ((int) $order->discount_paise > 0 && (int) $order->discount_paise !== (int) $order->deal_discount_paise)
                            <div class="is-good">
                                <dt>Discount</dt>
                                <dd>−{{ $formatPaise((int) $order->discount_paise) }}</dd>
                            </div>
                        @endif
                        <div class="totals__grand">
                            <dt>Total paid</dt>
                            <dd data-testid="confirmation-payable">{{ $order->is_subscription ? 'Included in your plan' : $formatPaise((int) $order->payable_amount_paise) }}</dd>
                        </div>
                        @if ((int) $order->wallet_paise > 0)
                            <div>
                                <dt>Paid from wallet</dt>
                                <dd data-testid="confirmation-wallet">{{ $formatPaise((int) $order->wallet_paise) }}</dd>
                            </div>
                        @endif
                    </dl>

                    @if (filled($order->delivery_instructions))
                        <p class="confirm-instructions" data-testid="confirmation-instructions">
                            <b>Delivery note:</b> {{ $order->delivery_instructions }}
                        </p>
                    @endif
                </section>

                <section class="plain-card confirm-next-card" aria-label="What happens next">
                    <h2 class="confirm-section-title">What happens next</h2>
                    <ol class="confirm-steps">
                        <li>
                            <span class="confirm-step__icon"><x-storefront.icon name="check" class="icon-4" /></span>
                            <div>
                                <b>Confirmed</b>
                                <p>Your harvest order is locked in with our store team.</p>
                            </div>
                        </li>
                        <li>
                            <span class="confirm-step__icon"><x-storefront.icon name="shopping-basket" class="icon-4" /></span>
                            <div>
                                <b>Packed from partner farms</b>
                                <p>Fresh produce is hand-sorted and packed in eco-friendly crates.</p>
                            </div>
                        </li>
                        <li>
                            <span class="confirm-step__icon"><x-storefront.icon name="truck" class="icon-4" /></span>
                            <div>
                                <b>Delivered at your slot</b>
                                <p>Brought straight to your doorstep in your chosen window.</p>
                            </div>
                        </li>
                    </ol>
                </section>

                <div class="confirm-actions">
                    <button type="button" class="btn btn-primary" wire:click="viewOrder" data-testid="confirmation-view-order">
                        View order
                    </button>
                    <a class="btn btn-outline" href="{{ route('storefront.home') }}">
                        Continue shopping
                    </a>
                    @if ($order->invoice)
                        <a class="btn btn-outline" href="{{ route('storefront.orders.invoice', $order->order_code) }}">
                            Download invoice {{ $order->invoice->invoice_number }}
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </main>
</div>
