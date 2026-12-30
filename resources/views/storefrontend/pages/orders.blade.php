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

            @if (($paymentRecoveryAttempts ?? collect())->isNotEmpty())
                @php
                    $recoveryLines = collect($paymentRecoverySummary['lines'] ?? []);
                    $recoveryBaskets = collect($paymentRecoverySummary['basket_lines'] ?? []);
                    $allRecoveryItems = $recoveryLines->map(static fn (array $line): array => [
                        'name' => (string) ($line['name'] ?? ''),
                        'qty' => trim(($line['quantity'] ?? '').' × '.($line['package_label'] ?? '')),
                    ])->merge($recoveryBaskets->map(static fn (array $line): array => [
                        'name' => (string) ($line['name'] ?? ''),
                        'qty' => trim(($line['quantity'] ?? '').' × basket'),
                    ]))->filter(static fn (array $item): bool => $item['name'] !== '')->values();
                    $firstRecoveryItem = $allRecoveryItems->first();
                    $extraRecoveryCount = max(0, $allRecoveryItems->count() - 1);
                @endphp
                <div class="recovery-stack" data-testid="orders-payment-recovery">
                    @foreach ($paymentRecoveryAttempts as $attempt)
                        @php
                            $rawStatus = strtolower((string) ($attempt->status->value ?? ''));
                            $statusLabel = match ($rawStatus) {
                                'abandoned' => 'Not completed',
                                'failed' => 'Failed',
                                'pending', 'initiated', 'created' => 'Pending',
                                default => ucfirst(str_replace('_', ' ', $rawStatus)),
                            };
                            $statusTone = $rawStatus === 'failed' ? 'is-danger' : 'is-warn';
                            $titleId = 'recovery-title-'.$attempt->id;
                        @endphp
                        <section
                            class="recovery-card"
                            aria-labelledby="{{ $titleId }}"
                            wire:key="recovery-attempt-{{ $attempt->id }}"
                            data-testid="orders-payment-recovery-card-{{ $attempt->public_reference }}"
                        >
                            <header class="recovery-card__head">
                                <div class="recovery-card__head-left">
                                    <span class="recovery-card__icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                    </span>
                                    <div class="min-w-0">
                                        <h2 id="{{ $titleId }}" class="recovery-card__title">Payment Not Completed</h2>
                                        <p class="recovery-card__desc">Your cart is still available. Retry payment without creating an order until the payment succeeds.</p>
                                    </div>
                                </div>
                                <span
                                    class="recovery-status-pill {{ $statusTone }}"
                                    title="{{ $rawStatus }}"
                                    data-testid="orders-payment-recovery-status"
                                >
                                    {{ $statusLabel }}
                                </span>
                            </header>

                            <div class="recovery-card__body">
                                <div class="recovery-col">
                                    <span class="recovery-col__label">Checkout reference</span>
                                    <div
                                        class="recovery-ref-row"
                                        x-data="{
                                            copied: false,
                                            copyRef(text) {
                                                if (navigator.clipboard && navigator.clipboard.writeText) {
                                                    navigator.clipboard.writeText(text).catch(() => {});
                                                }
                                                this.copied = true;
                                                window.setTimeout(() => { this.copied = false; }, 1500);
                                            }
                                        }"
                                    >
                                        <strong class="recovery-ref-code" data-testid="orders-payment-recovery-reference">{{ $attempt->public_reference }}</strong>
                                        <button
                                            type="button"
                                            class="recovery-copy-btn"
                                            @click="copyRef(@js($attempt->public_reference))"
                                            aria-label="Copy checkout reference {{ $attempt->public_reference }}"
                                            data-testid="orders-payment-recovery-copy"
                                        >
                                            <svg x-show="!copied" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
                                            <span x-show="copied" x-cloak class="recovery-copied-tag">Copied</span>
                                        </button>
                                    </div>
                                </div>

                                <div class="recovery-col">
                                    <span class="recovery-col__label">Items</span>
                                    @if ($firstRecoveryItem)
                                        <p class="recovery-item-name">
                                            {{ $firstRecoveryItem['name'] }}
                                            @if ($extraRecoveryCount > 0)
                                                <span class="recovery-item-more">+{{ $extraRecoveryCount }} more</span>
                                            @endif
                                        </p>
                                        @if ($firstRecoveryItem['qty'] !== '' && $firstRecoveryItem['qty'] !== '×')
                                            <p class="recovery-item-qty">{{ $firstRecoveryItem['qty'] }}</p>
                                        @endif
                                    @else
                                        <p class="recovery-item-name">Cart items ready</p>
                                    @endif
                                </div>

                                <div class="recovery-col recovery-col--pay-cta">
                                    <div class="recovery-amount-wrap">
                                        <span class="recovery-col__label">Payable now</span>
                                        <strong class="recovery-amount" data-testid="orders-payment-recovery-amount">
                                            {{ \App\Livewire\Storefront\Orders::formatPaise((int) $attempt->amount_paise) }}
                                        </strong>
                                    </div>
                                </div>

                                <div class="recovery-col recovery-col--action">
                                    <a
                                        class="btn btn-primary recovery-retry-btn"
                                        href="{{ route('storefront.checkout') }}"
                                        aria-label="Retry payment for {{ $attempt->public_reference }}"
                                        data-testid="orders-payment-recovery-retry"
                                    >
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg>
                                        <span>Retry Payment</span>
                                    </a>
                                </div>
                            </div>
                        </section>
                    @endforeach
                </div>
            @endif

            @if ($orders === null || ($orders->total() === 0 && $filter === 'all' && $search === '' && ($paymentRecoveryAttempts ?? collect())->isEmpty()))
                <section class="empty empty--orders" data-testid="orders-empty">
                    <span class="empty-icon empty-icon--lg"><x-storefront.icon name="shopping-basket" class="icon-5" /></span>
                    <h2>No previous orders?</h2>
                    <p>Your farm-fresh basket awaits with today's morning harvest straight from our partner farms.</p>
                    <a class="btn btn-primary" href="{{ route('storefront.home') }}">
                        <x-storefront.icon name="shopping-basket" class="icon-4" /> Browse Fresh Produce
                    </a>
                </section>
            @elseif ($orders !== null)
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
                                            <p class="order-head__id">
                                                #{{ $order->order_code }}
                                                @if ($order->is_subscription)
                                                    <span class="status-pill" data-testid="order-sub-tag-{{ $order->order_code }}" style="margin-left:6px;background:#e8f4ec;color:#1b4d3e;font-size:11px;padding:2px 8px;">Subscription</span>
                                                @endif
                                            </p>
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
                                    @if ($isActive)
                                        @php
                                            $cardCurrentStep = collect(OrdersPage::popupProgressSteps($order))
                                                ->first(static fn (array $s): bool => $s['state'] === 'current')
                                                ?? collect(OrdersPage::popupProgressSteps($order))->last();
                                        @endphp
                                        <section class="status-progress" aria-label="Order progress" data-testid="order-card-tracker-{{ $order->order_code }}">
                                            <div class="status-progress__head">
                                                <h3 class="status-progress__title">Order progress</h3>
                                                @if (! empty($cardCurrentStep['at']))
                                                    <span class="status-progress__time">{{ $cardCurrentStep['at'] }}</span>
                                                @endif
                                            </div>
                                            <x-storefront.order-tracker :order="$order" />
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
                                                            <p>{{ $order->is_subscription ? 'Included in your plan' : OrdersPage::formatPaise((int) $item->merchandiseNetPaise()) }}</p>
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
                                                    <p class="paid-box__amount" data-testid="order-total-{{ $order->order_code }}">{{ $order->is_subscription ? 'Included in your plan' : OrdersPage::formatPaise((int) $order->payable_amount_paise) }}</p>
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
                                                    <b data-testid="order-total-{{ $order->order_code }}-foot">{{ $order->is_subscription ? 'Included in your plan' : OrdersPage::formatPaise((int) $order->payable_amount_paise) }}</b>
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
                                @if ($detail->is_subscription)
                                    <span class="status-pill" data-testid="order-detail-sub-tag" style="background:#e8f4ec;color:#1b4d3e;font-size:11px;padding:2px 8px;">Subscription</span>
                                @endif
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
                        <div class="order-dialog__stepper">
                            <x-storefront.order-stepper :order="$detail" />
                        </div>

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
                                            @if ($detail->is_subscription)
                                                <b>Included in your plan</b>
                                            @else
                                                <b>{{ OrdersPage::formatPaise((int) $item->merchandiseNetPaise()) }}</b>
                                                @if ($item->deal_unit_price_paise !== null)
                                                    <span class="muted" data-testid="order-item-deal-unit-{{ $item->id }}">
                                                        <s>{{ OrdersPage::formatPaise((int) $item->unit_price_paise) }}</s>
                                                        {{ OrdersPage::formatPaise((int) $item->deal_unit_price_paise) }} each
                                                    </span>
                                                @else
                                                    <span class="muted">{{ OrdersPage::formatPaise((int) $item->unit_price_paise) }} each</span>
                                                @endif
                                            @endif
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
                                <b>{{ $detail->is_subscription ? 'Included in your plan' : OrdersPage::formatPaise((int) $detail->payable_amount_paise) }}</b>
                            </div>
                            @if ((int) $detail->wallet_paise > 0)
                                <div class="payment-summary__total" data-testid="order-detail-wallet">
                                    <span>Paid from wallet</span>
                                    <b>{{ OrdersPage::formatPaise((int) $detail->wallet_paise) }}</b>
                                </div>
                            @endif
                            @php $cashbackNotice = app(\App\Services\OrderCashbackService::class)->customerNoticeFor($detail); @endphp
                            @if ($cashbackNotice !== null)
                                <div class="payment-summary__total" data-testid="order-detail-cashback">
                                    @if ($cashbackNotice['state'] === 'credited')
                                        <span>Cashback credited</span>
                                    @elseif ($cashbackNotice['state'] === 'cancelled')
                                        <span data-testid="order-detail-cashback-cancelled">Cashback cancelled — order was cancelled</span>
                                    @else
                                        <span>Cashback to be credited after delivery</span>
                                    @endif
                                    <b>{{ OrdersPage::formatPaise($cashbackNotice['amount_paise']) }}</b>
                                </div>
                            @endif
                        </section>

                        @if ($detail->refunds->isNotEmpty())
                            <section class="payment-summary" aria-label="Refunds" data-testid="order-detail-refunds">
                                <div class="payment-summary__head">
                                    <h3 class="order-dialog__section-title">Refunds</h3>
                                </div>
                                @foreach ($detail->refunds as $refund)
                                    <div data-testid="order-detail-refund">
                                        <div class="payment-summary__head">
                                            <b>{{ OrdersPage::formatPaise((int) $refund->amount_paise) }}</b>
                                            <span class="payment-chip" data-testid="order-detail-refund-status">{{ $refund->status->customerLabel() }}</span>
                                        </div>
                                        <dl>
                                            @foreach (OrdersPage::refundTimeline($refund) as $step)
                                                <div><dt>{{ $step['label'] }}</dt><dd>{{ $step['at'] ?? '—' }}</dd></div>
                                            @endforeach
                                        </dl>
                                    </div>
                                @endforeach
                            </section>
                        @endif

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
                        <a
                            href="{{ route('storefront.support.create', ['order' => $detail->order_code]) }}"
                            class="btn btn-secondary"
                            data-testid="order-report-issue"
                        >
                            Report an Issue
                        </a>
                        <button type="button" class="btn btn-secondary" wire:click="closeOrder" data-testid="order-detail-close">Back to orders</button>
                    </footer>
                </div>
            </div>
        @endif
    </main>

    @include('storefrontend.partials.footer')
</div>
