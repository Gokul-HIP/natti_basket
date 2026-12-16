<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="confirmation-main">
        <div class="wrap page-pad">
            @if ($order === null)
                <section class="empty">
                    <h2>Order not found</h2>
                    <p>Open the confirmation link from your checkout, or review your orders.</p>
                    <a class="btn btn-primary" href="{{ route('storefront.orders') }}">My Orders</a>
                </section>
            @else
                @php
                    $address = $order->delivery_address_snapshot ?? [];
                    $formatPaise = static function (int $paise): string {
                        $rupees = $paise / 100;

                        return '₹'.number_format($rupees, fmod($rupees, 1.0) === 0.0 ? 0 : 2);
                    };
                    $confirmed = $order->order_status->value === 'confirmed';
                @endphp
                <div class="page-head">
                    <div>
                        <p class="eyebrow">Order confirmation</p>
                        <h1 class="display-title" data-testid="confirmation-code">{{ $order->order_code }}</h1>
                    </div>
                </div>
                <section class="plain-card">
                    <p data-testid="confirmation-status">
                        @if ($confirmed)
                            Your order is confirmed and stock has been reserved.
                        @elseif ($order->payment_status->value === 'paid')
                            Payment was received. Stock reservation is still being finished, so this is not a stock-confirmed order yet.
                        @else
                            Payment status: {{ $order->payment_status->label() }}. Order status: {{ $order->order_status->label() }}.
                        @endif
                    </p>
                    <dl class="totals">
                        <div>
                            <dt>Subtotal</dt>
                            <dd data-testid="confirmation-subtotal">{{ $formatPaise((int) $order->subtotal_paise) }}</dd>
                        </div>
                        @if ((int) $order->coupon_discount_paise > 0)
                            <div class="is-good" data-testid="confirmation-coupon-discount">
                                <dt>Coupon Discount</dt>
                                <dd>−{{ $formatPaise((int) $order->coupon_discount_paise) }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt>Payable</dt>
                            <dd data-testid="confirmation-payable">{{ $formatPaise((int) $order->payable_amount_paise) }}</dd>
                        </div>
                        <div>
                            <dt>Payment</dt>
                            <dd data-testid="confirmation-payment">{{ $order->payment_status->label() }}</dd>
                        </div>
                        <div>
                            <dt>Delivery</dt>
                            <dd data-testid="confirmation-delivery">
                                {{ $order->scheduled_delivery_date?->timezone('Asia/Kolkata')->format('d M Y') ?? 'Unscheduled' }}
                                @if ($slotLabel)
                                    • {{ $slotLabel }}
                                @endif
                            </dd>
                        </div>
                    </dl>
                    <div data-testid="confirmation-address">
                        <p><b>{{ $address['recipient_name'] ?? 'Recipient' }}</b> • {{ $address['phone'] ?? '' }}</p>
                        <p>{{ $address['address_line_1'] ?? '' }}</p>
                        <p>{{ $address['area_name'] ?? '' }}, {{ $address['city_name'] ?? '' }} {{ $address['pincode'] ?? '' }}</p>
                    </div>
                    @if (filled($order->delivery_instructions))
                        <p data-testid="confirmation-instructions">Instructions: {{ $order->delivery_instructions }}</p>
                    @endif
                    <ul class="review-lines" data-testid="confirmation-items">
                        @foreach ($order->items as $item)
                            <li wire:key="confirm-item-{{ $item->id }}">
                                <div>
                                    <b>{{ $item->product_name_snapshot }}</b>
                                    <span>{{ $item->package_label_snapshot }}</span>
                                </div>
                                <strong>{{ $formatPaise((int) $item->line_subtotal_paise) }}</strong>
                            </li>
                        @endforeach
                    </ul>
                    @if ($order->invoice)
                        <a href="{{ route('storefront.orders.invoice', $order->order_code) }}">Download invoice {{ $order->invoice->invoice_number }}</a>
                    @endif
                    <a class="btn btn-primary" href="{{ route('storefront.orders.show', $order->order_code) }}">View order</a>
                </section>
            @endif
        </div>
    </main>
</div>
