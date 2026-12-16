{{-- Livewire owns order history; page JS only mounts chrome. Icons are Blade SVGs. --}}
@php
    use App\Livewire\Storefront\Orders as OrdersPage;
@endphp
<div>
    @include('storefrontend.partials.header')

    <main id="main" data-testid="orders-main">
        <div class="wrap page-pad">
            <div class="page-head">
                <div>
                    <nav class="eyebrow" aria-label="Breadcrumb">
                        <a href="{{ route('storefront.profile') }}">Account</a> • <span aria-current="page">My Orders</span>
                    </nav>
                    <h1 class="display-title">My Orders</h1>
                    <p class="lede">Track and manage your recent farm-to-kitchen harvest orders.</p>
                </div>
                <span class="count-chip member-chip">
                    <x-storefront.icon name="shield-check" class="icon-4" />
                    100% Traceable Harvest • Direct from Karnataka Partner Farms
                </span>
            </div>

            @if ($orders === null || ($orders->total() === 0 && $filter === 'all' && $search === ''))
                <section class="empty empty--orders" data-testid="orders-empty">
                    <span class="empty-icon empty-icon--lg"><x-storefront.icon name="shopping-basket" class="icon-5" /></span>
                    <h2>No previous orders?</h2>
                    <p>Your farm-fresh basket awaits with today's morning harvest straight from our partner farms.</p>
                    <a class="btn btn-primary" href="{{ route('storefront.home') }}">
                        <x-storefront.icon name="shopping-basket" class="icon-4" /> Browse Fresh Produce
                    </a>
                </section>
            @else
                <div class="orders-tools">
                    <div role="group" aria-label="Order filter" class="filter-pills">
                        @foreach ($filters as $item)
                            <button
                                type="button"
                                aria-pressed="{{ $filter === $item['id'] ? 'true' : 'false' }}"
                                wire:click="setFilter('{{ $item['id'] }}')"
                                data-testid="orders-filter-{{ $item['id'] }}"
                            >
                                {{ $item['label'] }} <small>({{ $counts[$item['id']] ?? 0 }})</small>
                            </button>
                        @endforeach
                    </div>
                    <label class="search-orders">
                        <x-storefront.icon name="search" class="icon-4" />
                        <input
                            type="search"
                            wire:model.live.debounce.300ms="search"
                            placeholder="Search order id or produce"
                            aria-label="Search orders"
                            data-testid="orders-search"
                        >
                    </label>
                </div>

                @if ($orders->isEmpty())
                    <section class="empty empty--orders" data-testid="orders-no-match">
                        <span class="empty-icon empty-icon--lg"><x-storefront.icon name="search-x" class="icon-5" /></span>
                        <h2>No matching orders</h2>
                        <p>We couldn't find any orders for this filter or search. Try a different order ID or item name.</p>
                        <button type="button" class="btn btn-secondary" wire:click="clearFilters" data-testid="orders-clear-filters">Clear filters</button>
                    </section>
                @else
                    <div class="stack orders-stack" data-testid="orders-list">
                        @foreach ($orders as $order)
                            @php
                                $placedAt = $order->placed_at ?? $order->created_at;
                                $snapshot = is_array($order->delivery_address_snapshot) ? $order->delivery_address_snapshot : null;
                                $recipient = (string) ($snapshot['recipient_name'] ?? '');
                                $isActive = OrdersPage::isActiveOrder($order);
                                $isCancelled = OrdersPage::isCancelledOrder($order);
                                $paymentMethod = OrdersPage::paymentMethodLabel($order);
                                $progressSteps = $isActive ? OrdersPage::orderProgressSteps($order) : collect();
                            @endphp
                            <article
                                class="order-card{{ $isActive ? ' order-card--active' : ($isCancelled ? ' order-card--cancelled' : ' order-card--delivered') }}"
                                aria-label="Order {{ $order->order_code }}"
                                data-testid="order-card-{{ $order->order_code }}"
                                wire:key="order-{{ $order->id }}"
                            >
                                <header class="order-head">
                                    <div class="order-head__meta">
                                        <div>
                                            <p class="eyebrow">Order Number</p>
                                            <p class="order-head__id">#{{ $order->order_code }}</p>
                                        </div>
                                        <span class="order-head__rule" aria-hidden="true"></span>
                                        <div>
                                            <p class="eyebrow">Placed On</p>
                                            <p class="order-head__placed">{{ $placedAt?->timezone(config('app.timezone'))->format('d M Y • h:i A') }}</p>
                                        </div>
                                    </div>
                                    <span class="status-pill {{ OrdersPage::statusPillClass($order) }}" data-testid="order-status-{{ $order->order_code }}">
                                        @if ($isCancelled)
                                            <x-storefront.icon name="x-circle" class="icon-sm" />
                                        @elseif ($isActive)
                                            <x-storefront.icon name="truck" class="icon-sm" />
                                        @else
                                            <x-storefront.icon name="check-circle-2" class="icon-sm" />
                                        @endif
                                        {{ $order->order_status?->label() }}
                                        @if (! $isActive && ! $isCancelled && $order->delivered_at)
                                            • {{ $order->delivered_at->timezone(config('app.timezone'))->format('d M • h:i A') }}
                                        @endif
                                        @if ($isCancelled && $order->cancelled_at)
                                            • {{ $order->cancelled_at->timezone(config('app.timezone'))->format('d M • h:i A') }}
                                        @endif
                                    </span>
                                </header>

                                <div class="order-body">
                                    @if ($isActive && $progressSteps->isNotEmpty())
                                        <section class="status-progress" aria-label="Order progress">
                                            <h3 class="status-progress__title">Order progress</h3>
                                            <ol class="status-progress__list">
                                                @foreach ($progressSteps as $step)
                                                    <li>
                                                        <b>{{ $step['label'] }}</b>
                                                        @if ($step['at'])
                                                            <span>{{ $step['at'] }}</span>
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ol>
                                        </section>
                                    @endif

                                    <section>
                                        <div class="card-head basket-head">
                                            <h3>Harvest Basket ({{ $order->items->count() }} {{ $order->items->count() === 1 ? 'Item' : 'Items' }})</h3>
                                            <span class="muted">Packed from partner farms</span>
                                        </div>

                                        @if ($isActive)
                                            <div class="tile-grid">
                                                @foreach ($order->items as $item)
                                                    @php $imageUrl = OrdersPage::itemImageUrl($item, $catalogue); @endphp
                                                    <article class="order-tile" data-testid="order-item-{{ $order->order_code }}-{{ $item->id }}">
                                                        @if ($imageUrl)
                                                            <img src="{{ $imageUrl }}" alt="">
                                                        @else
                                                            <span class="order-tile__placeholder" aria-hidden="true"><x-storefront.icon name="shopping-basket" class="icon-5" /></span>
                                                        @endif
                                                        <div>
                                                            <b>{{ $item->product_name_snapshot }}</b>
                                                            <p class="muted">{{ OrdersPage::packageLabel($item) }}</p>
                                                            <p>{{ OrdersPage::formatPaise((int) $item->merchandiseNetPaise()) }}</p>
                                                        </div>
                                                    </article>
                                                @endforeach
                                            </div>
                                        @else
                                            <div class="compact-row">
                                                <div class="tile-grid">
                                                    @foreach ($order->items as $item)
                                                        @php $imageUrl = OrdersPage::itemImageUrl($item, $catalogue); @endphp
                                                        <article class="order-tile" data-testid="order-item-{{ $order->order_code }}-{{ $item->id }}">
                                                            @if ($imageUrl)
                                                                <img src="{{ $imageUrl }}" alt="">
                                                            @else
                                                                <span class="order-tile__placeholder" aria-hidden="true"><x-storefront.icon name="shopping-basket" class="icon-5" /></span>
                                                            @endif
                                                            <div>
                                                                <b>{{ $item->product_name_snapshot }}</b>
                                                                <p class="muted">{{ OrdersPage::packageLabel($item) }}</p>
                                                                <p>{{ OrdersPage::formatPaise((int) $item->merchandiseNetPaise()) }}</p>
                                                            </div>
                                                        </article>
                                                    @endforeach
                                                </div>
                                                <div class="paid-box">
                                                    <p class="muted">{{ $isCancelled ? 'Order Total' : 'Total Paid' }}@if ($paymentMethod) ({{ $paymentMethod }})@endif</p>
                                                    <p class="paid-box__amount" data-testid="order-total-{{ $order->order_code }}">{{ OrdersPage::formatPaise((int) $order->payable_amount_paise) }}</p>
                                                    <p class="muted">Payment: {{ $order->payment_status?->label() }}</p>
                                                    @if (! $isCancelled && $order->delivered_at)
                                                        <p class="muted">Delivered {{ $order->delivered_at->timezone(config('app.timezone'))->format('d M Y • h:i A') }}</p>
                                                    @endif
                                                    @if ($isCancelled && filled($order->cancellation_reason))
                                                        <p class="muted text-danger">{{ $order->cancellation_reason }}</p>
                                                    @endif
                                                </div>
                                            </div>
                                        @endif
                                    </section>

                                    <div class="order-foot">
                                        <div class="order-foot__info">
                                            @if ($snapshot)
                                                <p>
                                                    <x-storefront.icon name="map-pin" class="icon-4 text-primary" />
                                                    <span>
                                                        <small>Deliver to:</small>
                                                        <b>
                                                            @if ($recipient !== ''){{ $recipient }} • @endif
                                                            {{ OrdersPage::formatAddressSnapshot($snapshot) }}
                                                        </b>
                                                    </span>
                                                </p>
                                            @endif
                                            @if ($order->scheduled_delivery_date || filled($order->delivery_slot))
                                                <p>
                                                    <x-storefront.icon name="clock" class="icon-4 text-primary" />
                                                    <span>
                                                        <small>Delivery slot:</small>
                                                        <b>
                                                            {{ $order->scheduled_delivery_date?->format('d M Y') }}
                                                            @if ($order->scheduled_delivery_date && filled($order->delivery_slot)) • @endif
                                                            {{ $order->delivery_slot }}
                                                        </b>
                                                    </span>
                                                </p>
                                            @endif
                                            <p>
                                                <x-storefront.icon name="wallet" class="icon-4 text-primary" />
                                                <span>
                                                    <small>Payment:</small>
                                                    <b data-testid="order-total-{{ $order->order_code }}-foot">{{ OrdersPage::formatPaise((int) $order->payable_amount_paise) }}</b>
                                                    <span class="status-line">{{ $order->payment_status?->label() }}@if ($paymentMethod) • {{ $paymentMethod }}@endif</span>
                                                </span>
                                            </p>
                                        </div>
                                        <div class="order-actions">
                                            <button
                                                type="button"
                                                class="btn btn-secondary"
                                                wire:click="openOrder('{{ $order->order_code }}')"
                                                data-order-trigger="{{ $order->order_code }}"
                                                data-testid="order-details-{{ $order->order_code }}"
                                            >
                                                <x-storefront.icon name="file-text" class="icon-4" /> Order Details
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    <div class="orders-pagination" data-testid="orders-pagination">
                        {{ $orders->links() }}
                    </div>
                @endif
            @endif
        </div>

        @if ($detail)
            @php
                $detailSnapshot = is_array($detail->delivery_address_snapshot) ? $detail->delivery_address_snapshot : null;
                $detailPlaced = $detail->placed_at ?? $detail->created_at;
                $detailPaymentMethod = OrdersPage::paymentMethodLabel($detail);
                $detailSteps = OrdersPage::popupProgressSteps($detail);
                $detailCancelled = OrdersPage::isCancelledOrder($detail);
                $detailActive = OrdersPage::isActiveOrder($detail);
            @endphp
            <div class="dialog order-dialog" data-testid="order-detail-dialog">
                <button type="button" class="dialog__overlay" wire:click="closeOrder" aria-label="Close"></button>
                <div class="dialog__panel order-dialog__panel" role="dialog" aria-modal="true" aria-labelledby="order-dialog-title" tabindex="-1">
                    <div class="order-dialog__handle" aria-hidden="true"><span></span></div>

                    <header class="order-dialog__head">
                        <div class="order-dialog__head-copy">
                            <div class="order-dialog__title-row">
                                <h2 class="dialog__title" id="order-dialog-title">Order #{{ $detail->order_code }}</h2>
                                <span class="status-pill {{ OrdersPage::statusPillClass($detail) }}">
                                    {{ $detail->order_status?->label() }}
                                </span>
                            </div>
                            <p class="order-dialog__placed" data-testid="order-detail-meta">
                                Placed {{ $detailPlaced?->timezone(config('app.timezone'))->format('d M Y • h:i A') }}
                            </p>
                        </div>
                        <button type="button" class="dialog__close" wire:click="closeOrder" aria-label="Close" data-testid="order-detail-x">
                            <x-storefront.icon name="x" class="icon-4" />
                        </button>
                    </header>

                    <div class="order-dialog__body" data-testid="order-detail-scroll">
                        <section class="order-stepper{{ $detailCancelled ? ' is-cancelled' : '' }}" aria-label="Order progress">
                            <ol class="order-stepper__list">
                                @foreach ($detailSteps as $step)
                                    <li class="order-stepper__step is-{{ $step['state'] }}">
                                        <span class="order-stepper__dot" aria-hidden="true">
                                            @if ($step['state'] === 'done')
                                                <x-storefront.icon name="check" class="icon-3" />
                                            @elseif ($step['state'] === 'cancelled')
                                                <x-storefront.icon name="x" class="icon-3" />
                                            @endif
                                        </span>
                                        <div class="order-stepper__copy">
                                            <b>{{ $step['label'] }}</b>
                                            @if ($step['at'])
                                                <span>{{ $step['at'] }}</span>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        </section>

                        <section aria-label="Ordered items" data-testid="order-detail-items">
                            <h3 class="order-dialog__section-title">Items ({{ $detail->items->count() }})</h3>
                            <ul class="breakdown-list">
                                @foreach ($detail->items as $item)
                                    @php $imageUrl = OrdersPage::itemImageUrl($item, $catalogue); @endphp
                                    <li class="breakdown-line">
                                        <span class="order-item-thumb{{ $imageUrl ? '' : ' is-placeholder' }}">
                                            @if ($imageUrl)
                                                <img src="{{ $imageUrl }}" alt="{{ $item->product_name_snapshot }}" width="56" height="56">
                                            @else
                                                <x-storefront.icon name="shopping-basket" class="icon-5" />
                                            @endif
                                        </span>
                                        <div class="breakdown-line__copy">
                                            <b>{{ $item->product_name_snapshot }}</b>
                                            <p class="muted">{{ OrdersPage::packageLabel($item) }}</p>
                                        </div>
                                        <div class="breakdown-line__price">
                                            <b>{{ OrdersPage::formatPaise((int) $item->merchandiseNetPaise()) }}</b>
                                            <span class="muted">{{ OrdersPage::formatPaise((int) $item->unit_price_paise) }} each</span>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </section>

                        <section class="payment-summary" aria-label="Payment summary" data-testid="order-detail-totals">
                            <div class="payment-summary__head">
                                <h3 class="order-dialog__section-title">Payment Summary</h3>
                                <span class="payment-chip">
                                    {{ $detail->payment_status?->label() }}@if ($detailPaymentMethod) • {{ $detailPaymentMethod }}@endif
                                </span>
                            </div>
                            <dl>
                                <div><dt>Items Subtotal</dt><dd>{{ OrdersPage::formatPaise((int) $detail->subtotal_paise) }}</dd></div>
                                @if ((int) $detail->deal_discount_paise > 0)
                                    <div class="is-accent"><dt>Deal Discount</dt><dd>−{{ OrdersPage::formatPaise((int) $detail->deal_discount_paise) }}</dd></div>
                                @endif
                                @if ((int) $detail->coupon_discount_paise > 0)
                                    <div class="is-accent" data-testid="order-detail-coupon-discount">
                                        <dt>
                                            <span class="payment-summary__coupon-label">
                                                <x-storefront.icon name="ticket-percent" class="icon-4" data-testid="order-detail-coupon-icon" />
                                                Coupon Discount
                                            </span>
                                        </dt>
                                        <dd>−{{ OrdersPage::formatPaise((int) $detail->coupon_discount_paise) }}</dd>
                                    </div>
                                @elseif ((int) $detail->discount_paise > 0)
                                    <div class="is-accent"><dt>Discount</dt><dd>−{{ OrdersPage::formatPaise((int) $detail->discount_paise) }}</dd></div>
                                @endif
                                @if ((int) $detail->admin_adjustment_paise !== 0)
                                    <div><dt>Adjustment</dt><dd>{{ ((int) $detail->admin_adjustment_paise) < 0 ? '−' : '' }}{{ OrdersPage::formatPaise(abs((int) $detail->admin_adjustment_paise)) }}</dd></div>
                                @endif
                                <div><dt>Delivery Charge</dt><dd>{{ (int) $detail->delivery_charge_paise === 0 ? 'FREE' : OrdersPage::formatPaise((int) $detail->delivery_charge_paise) }}</dd></div>
                            </dl>
                            <div class="payment-summary__total">
                                <span>Grand Total</span>
                                <b>{{ OrdersPage::formatPaise((int) $detail->payable_amount_paise) }}</b>
                            </div>
                        </section>

                        <section class="order-dialog__delivery" aria-label="Delivery address" data-testid="order-detail-address">
                            <h3 class="order-dialog__section-title">Delivery</h3>
                            @if ($detailSnapshot)
                                <p class="order-dialog__addr">
                                    <x-storefront.icon name="map-pin" class="icon-4" />
                                    <span>
                                        <b>{{ $detailSnapshot['recipient_name'] ?? '' }}</b>@if (! empty($detailSnapshot['phone'])) • {{ $detailSnapshot['phone'] }}@endif
                                        <br>{{ OrdersPage::formatAddressSnapshot($detailSnapshot) }}
                                        @if (! empty($detailSnapshot['landmark']))
                                            <br>Landmark: {{ $detailSnapshot['landmark'] }}
                                        @endif
                                    </span>
                                </p>
                            @else
                                <p class="muted">Delivery address snapshot is not available for this order.</p>
                            @endif
                            @if ($detail->scheduled_delivery_date || filled($detail->delivery_slot))
                                <p class="order-dialog__slot">
                                    <x-storefront.icon name="calendar" class="icon-4" />
                                    <span>
                                        {{ $detail->scheduled_delivery_date?->format('d M Y') }}
                                        @if ($detail->scheduled_delivery_date && filled($detail->delivery_slot)) • @endif
                                        {{ $detail->delivery_slot }}
                                    </span>
                                </p>
                            @endif
                            @if (filled($detail->delivery_instructions))
                                <p class="muted">Instructions: {{ $detail->delivery_instructions }}</p>
                            @endif
                            @if ($detail->invoice)
                                <p class="order-dialog__invoice"><a href="{{ route('storefront.orders.invoice', $detail->order_code) }}">Download invoice {{ $detail->invoice->invoice_number }}</a></p>
                            @endif
                        </section>
                    </div>

                    <footer class="order-dialog__foot">
                        <button type="button" class="btn btn-secondary" wire:click="closeOrder" data-testid="order-detail-close">Back to orders</button>
                    </footer>
                </div>
            </div>
        @endif
    </main>

    @include('storefrontend.partials.footer')
</div>
