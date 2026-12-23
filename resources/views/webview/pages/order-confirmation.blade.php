@php
    $fmt = [\App\Livewire\Webview\Concerns\InteractsWithWebview::class, 'formatPaise'];
    $isConfirmed = $state === \App\Livewire\Webview\OrderConfirmation::STATE_CONFIRMED;
    $isRefunding = $state === \App\Livewire\Webview\OrderConfirmation::STATE_REFUNDING;
    $isPending = $state === \App\Livewire\Webview\OrderConfirmation::STATE_PENDING;
    $reference = $order?->order_code ?? $attempt?->public_reference ?? '';
@endphp
<div @if ($isPending) wire:poll.4s @endif>
    <main id="main" data-testid="order-confirmation" data-state="{{ $state }}">
        <div class="wrap page-pad">
            <div class="confirm">
                <section class="plain-card confirm-hero">
                    <span class="confirm-hero__icon">
                        @include('webview.partials.icon', ['name' => $isConfirmed ? 'package-check' : 'alert-triangle', 'class' => 'icon-8'])
                    </span>
                    <p class="eyebrow eyebrow--primary">Reference • <span data-testid="confirmation-reference">{{ $reference }}</span></p>

                    @if ($isConfirmed)
                        <h1 data-testid="confirmation-heading">Order Confirmed</h1>
                        <p class="muted">Thank you! Your payment was received and your order is placed. A confirmation is also being sent on WhatsApp.</p>
                    @elseif ($isPending)
                        <h1 data-testid="confirmation-heading">Confirming your payment</h1>
                        <p class="muted" data-testid="confirmation-pending">We are waiting for the payment confirmation from Razorpay. This page refreshes automatically — please do not pay again.</p>
                    @elseif ($isRefunding)
                        <h1 data-testid="confirmation-heading">We could not place your order</h1>
                        <p class="muted" data-testid="confirmation-refunding">Your payment was received, but the order could not be completed (for example an item ran out of stock). The full amount is being refunded to your original payment method. You do not need to do anything.</p>
                    @elseif ($attempt?->failure_code === 'amount_mismatch')
                        <h1 data-testid="confirmation-heading">Payment needs a review</h1>
                        <p class="muted" data-testid="confirmation-failed">The amount received did not match your order, so no order was placed. Our team has been notified and will sort out any refund.</p>
                    @elseif ($state === \App\Livewire\Webview\OrderConfirmation::STATE_NOT_COMPLETED)
                        <h1 data-testid="confirmation-heading">Payment not completed</h1>
                        <p class="muted" data-testid="confirmation-failed">No payment was received for this checkout and no order was placed. Your basket is unchanged.</p>
                    @else
                        <h1 data-testid="confirmation-heading">Payment failed</h1>
                        <p class="muted" data-testid="confirmation-failed">The payment did not go through and no order was placed. Your basket is unchanged — you can try again.</p>
                    @endif

                    <div class="form-actions">
                        @if ($isConfirmed || $isPending || $isRefunding)
                            <a class="btn btn-outline" href="{{ route('whatsapp.webview.home') }}">
                                @include('webview.partials.icon', ['name' => 'shopping-bag', 'class' => 'icon-4'])
                                Continue Shopping
                            </a>
                        @else
                            <a class="btn btn-primary" href="{{ route('whatsapp.webview.checkout') }}">Back to Checkout</a>
                        @endif
                    </div>
                </section>

                @if ($cashbackPopupPaise > 0)
                    <x-cashback-popup
                        :reference="$order->order_code"
                        :amount-paise="$cashbackPopupPaise"
                        :wallet-url="route('whatsapp.webview.wallet')"
                    />
                @endif

                @if ($referralNotice !== null)
                    <div class="referral-box" role="status" data-testid="confirmation-referral"><p>{{ $referralNotice }}</p></div>
                @endif

                @if ($order !== null)
                    <div class="confirm-grid">
                        <section class="plain-card" aria-label="Delivery">
                            <h2>Delivery</h2>
                            <dl class="confirm-dl">
                                <div>
                                    <dt>Delivery date</dt>
                                    <dd data-testid="confirmation-delivery-date">{{ $order->scheduled_delivery_date?->format('l, j F Y') }}</dd>
                                </div>
                                <div>
                                    <dt>Time slot</dt>
                                    <dd>{{ $slotLabel }}</dd>
                                </div>
                            </dl>
                            <p class="confirm-strong" data-testid="confirmation-address-name">{{ $address['recipient_name'] ?? '' }}</p>
                            <p class="confirm-mobile">{{ $address['phone'] ?? '' }}</p>
                            <p class="confirm-instructions" data-testid="confirmation-address">
                                {{ collect([$address['address_line_1'] ?? null, $address['address_line_2'] ?? null, $address['landmark'] ?? null, $address['area_name'] ?? null, $address['city_name'] ?? null])->filter()->implode(', ') }}
                                – {{ $address['pincode'] ?? '' }}
                            </p>
                        </section>

                        <section class="plain-card" aria-label="Payment">
                            <h2>Payment</h2>
                            <dl class="confirm-dl">
                                <div>
                                    <dt>Status</dt>
                                    <dd class="confirm-status" data-testid="confirmation-payment-status">{{ $isRefunding ? 'Refund in progress' : $order->payment_status->label() }}</dd>
                                </div>
                                <div>
                                    <dt>Order status</dt>
                                    <dd>{{ $order->order_status->label() }}</dd>
                                </div>
                            </dl>
                        </section>
                    </div>

                    <section class="plain-card" aria-label="Order summary">
                        <h2>Order Summary</h2>
                        <ul class="confirm-items">
                            @foreach ($order->items as $item)
                                <li>
                                    <div>
                                        <b>{{ $item->product_name_snapshot }}</b>
                                        <span class="muted">{{ (int) $item->quantity }} × {{ $item->package_label_snapshot }}</span>
                                    </div>
                                    <strong>{{ $fmt((int) $item->net_line_paise) }}</strong>
                                </li>
                            @endforeach
                        </ul>

                        <dl class="confirm-dl confirm-summary">
                            <div>
                                <dt>Item subtotal</dt>
                                <dd>{{ $fmt((int) $order->subtotal_paise) }}</dd>
                            </div>
                            @if ((int) $order->discount_paise > 0)
                                <div>
                                    <dt>Savings</dt>
                                    <dd>-{{ $fmt((int) $order->discount_paise) }}</dd>
                                </div>
                            @endif
                            <div>
                                <dt>Delivery fee</dt>
                                <dd>{{ (int) $order->delivery_charge_paise === 0 ? 'Free' : $fmt((int) $order->delivery_charge_paise) }}</dd>
                            </div>
                            <div class="confirm-summary__total">
                                <dt>Total</dt>
                                <dd data-testid="confirmation-total">{{ $fmt((int) $order->payable_amount_paise) }}</dd>
                            </div>
                        </dl>
                    </section>
                @endif
            </div>
        </div>
    </main>
</div>
