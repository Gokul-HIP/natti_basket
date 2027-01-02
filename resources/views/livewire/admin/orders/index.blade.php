<div class="space-y-6">
    <x-admin.page-header
        title="Orders"
        subtitle="Manage customer orders, payments, store & partner assignments, fulfillment, and returns."
    >
        <x-slot:actions>
            <x-admin.button
                type="button"
                variant="secondary"
                icon="tune"
                @click="$dispatch('open-modal', 'auto-assign-settings-modal')"
            >
                Auto Assign Settings
            </x-admin.button>
            @can('orders.create')
                <x-admin.button href="{{ route('admin.orders.create') }}" variant="primary" icon="add_shopping_cart">
                    Create Manual Order
                </x-admin.button>
            @endcan
        </x-slot:actions>
    </x-admin.page-header>

    @if ($showSubStrip)
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
            <div class="min-w-0 flex-1">
                <x-subscription-today-strip :stats="$subStripStats" :date="$subStripDate" />
            </div>
            @if ($canManageSubs && $subRetryCount > 0)
                <x-admin.button
                    type="button"
                    variant="primary"
                    size="sm"
                    wire:click="retrySubscriptionOrders"
                    wire:confirm="Retry creating {{ $subRetryCount }} missing subscription {{ $subRetryCount === 1 ? 'order' : 'orders' }} for {{ $subStripDate->format('j M Y') }}?"
                    wire:loading.class="opacity-60 pointer-events-none"
                    wire:target="retrySubscriptionOrders"
                    data-testid="orders-retry-subscriptions-btn"
                    class="shrink-0 whitespace-nowrap"
                >
                    <span wire:loading.remove wire:target="retrySubscriptionOrders">Retry creating orders ({{ $subRetryCount }})</span>
                    <span wire:loading wire:target="retrySubscriptionOrders">Retrying…</span>
                </x-admin.button>
            @endif
        </div>
    @endif

    {{-- Quick views row (above filter bar) --}}
    <div class="flex flex-wrap items-center gap-2" role="tablist" aria-label="Order quick views" data-testid="orders-quick-views">
        <button
            type="button"
            role="tab"
            aria-selected="{{ $activeQuickView === 'all' ? 'true' : 'false' }}"
            wire:click="setQuickView('all')"
            data-testid="orders-quick-all"
            class="h-9 rounded-full border px-3.5 text-xs font-semibold transition-colors {{ $activeQuickView === 'all' ? 'border-primary bg-primary text-on-primary' : 'border-[var(--nb-border)] bg-card text-[var(--nb-text-primary)] hover:bg-[var(--nb-surface-muted)]' }}"
        >All orders</button>
        <button
            type="button"
            role="tab"
            aria-selected="{{ $activeQuickView === 'today' ? 'true' : 'false' }}"
            wire:click="setQuickView('today')"
            data-testid="orders-quick-today"
            class="h-9 rounded-full border px-3.5 text-xs font-semibold transition-colors {{ $activeQuickView === 'today' ? 'border-primary bg-primary text-on-primary' : 'border-[var(--nb-border)] bg-card text-[var(--nb-text-primary)] hover:bg-[var(--nb-surface-muted)]' }}"
        >Deliveries today ({{ $deliveriesTodayCount }})</button>
        <button
            type="button"
            role="tab"
            aria-selected="{{ $activeQuickView === 'tomorrow' ? 'true' : 'false' }}"
            wire:click="setQuickView('tomorrow')"
            data-testid="orders-quick-tomorrow"
            class="h-9 rounded-full border px-3.5 text-xs font-semibold transition-colors {{ $activeQuickView === 'tomorrow' ? 'border-primary bg-primary text-on-primary' : 'border-[var(--nb-border)] bg-card text-[var(--nb-text-primary)] hover:bg-[var(--nb-surface-muted)]' }}"
        >Deliveries tomorrow ({{ $deliveriesTomorrowCount }})</button>
    </div>

    <x-admin.card>
        @php
            $toneForPayment = fn (string $val): ?string => match ($val) {
                'paid' => 'ok',
                'unpaid', 'pending', 'partially_refunded', 'reconciliation_required' => 'warn',
                'failed', 'refunded' => 'bad',
                default => null,
            };
            $toneForDelivery = fn (string $val): ?string => match ($val) {
                'delivered' => 'ok',
                'store_assigned', 'partner_assigned', 'assigned', 'out_for_delivery', 'in_transit' => 'warn',
                'failed', 'delivery_failed', 'returned' => 'bad',
                default => null,
            };
        @endphp
        {{-- Two even rows of 4 controls at lg (2 cols at sm, 1 col on phones) --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4" data-testid="orders-filter-bar">
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Order code, customer, phone..."
                    class="h-9 w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 text-sm text-[var(--nb-text-primary)]"
                />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Payment status</label>
                <select wire:model.live="paymentStatus" class="h-9 w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Payment Statuses</option>
                    @foreach ($paymentStatusOptions as $value => $label)
                        @php $tone = $toneForPayment((string) $value); @endphp
                        <option value="{{ $value }}" @if($tone) data-tone="{{ $tone }}" @endif>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Delivery status</label>
                <select wire:model.live="deliveryStatus" class="h-9 w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Delivery Statuses</option>
                    @foreach ($deliveryStatusOptions as $value => $label)
                        @php $tone = $toneForDelivery((string) $value); @endphp
                        <option value="{{ $value }}" @if($tone) data-tone="{{ $tone }}" @endif>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Order type</label>
                <select wire:model.live="orderType" aria-label="Order type" class="h-9 w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All orders</option>
                    <option value="normal">Normal</option>
                    <option value="subscription">Subscription</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Date by</label>
                <select wire:model.live="dateBy" aria-label="Date by" class="h-9 w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 text-sm text-[var(--nb-text-primary)]">
                    <option value="order">Order date</option>
                    <option value="delivery">Delivery date</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">From date</label>
                <input
                    type="date"
                    wire:model.live="dateFrom"
                    aria-label="From date"
                    class="h-9 w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 text-sm text-[var(--nb-text-primary)]"
                />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">To date</label>
                <input
                    type="date"
                    wire:model.live="dateTo"
                    aria-label="To date"
                    class="h-9 w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 text-sm text-[var(--nb-text-primary)]"
                />
            </div>
            <div class="flex items-end">
                <x-admin.button type="button" variant="outline" size="sm" wire:click="clearFilters" data-testid="orders-clear-filters" class="h-9 w-full justify-center">
                    Clear filters
                </x-admin.button>
            </div>
        </div>
    </x-admin.card>

    {{-- Order status counts: single horizontal row (scroll-snap on narrow viewports, fits all 10 at 2xl) --}}
    @php
        $statusDot = [
            'pending_payment' => 'bg-amber-500',
            'placed' => 'bg-slate-500',
            'confirmed' => 'bg-emerald-500',
            'packing' => 'bg-amber-500',
            'ready_for_dispatch' => 'bg-blue-500',
            'completed' => 'bg-emerald-600',
            'cancelled' => 'bg-red-500',
            'return_pending' => 'bg-amber-500',
            'returned_to_store' => 'bg-slate-400',
        ];
    @endphp
    <div class="flex flex-nowrap gap-2.5 overflow-x-auto pb-1 snap-x snap-mandatory 2xl:grid 2xl:grid-cols-10 2xl:overflow-visible" data-testid="orders-status-cards">
        <button
            type="button"
            wire:click="filterByOrderStatus('')"
            title="Total orders"
            class="flex h-full min-w-[128px] shrink-0 snap-start flex-col justify-between rounded-xl border p-3 text-left transition-colors 2xl:min-w-0 {{ $orderStatus === '' ? 'border-primary bg-surface-container-low ring-1 ring-primary/30' : 'border-[var(--nb-border)] bg-card hover:bg-[var(--nb-surface-muted)]' }}"
            data-testid="orders-card-total"
        >
            <span class="flex items-center gap-1.5 text-xs font-medium text-[var(--nb-text-secondary)]">
                <span class="h-2 w-2 shrink-0 rounded-full bg-primary" aria-hidden="true"></span>
                <span class="truncate">Total orders</span>
            </span>
            <span class="mt-1 text-xl font-semibold text-[var(--nb-text-primary)]">{{ $totalOrders }}</span>
        </button>

        @foreach (\App\Enums\OrderStatus::cases() as $status)
            @php
                $isActive = $orderStatus === $status->value;
                $dot = $statusDot[$status->value] ?? 'bg-slate-400';
            @endphp
            <button
                type="button"
                wire:click="filterByOrderStatus('{{ $status->value }}')"
                title="{{ $status->label() }}"
                class="flex h-full min-w-[128px] shrink-0 snap-start flex-col justify-between rounded-xl border p-3 text-left transition-colors 2xl:min-w-0 {{ $isActive ? 'border-primary bg-surface-container-low ring-1 ring-primary/30' : 'border-[var(--nb-border)] bg-card hover:bg-[var(--nb-surface-muted)]' }}"
                data-testid="orders-card-{{ $status->value }}"
            >
                <span class="flex items-center gap-1.5 text-xs font-medium text-[var(--nb-text-secondary)]">
                    <span class="h-2 w-2 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
                    <span class="truncate">{{ $status->label() }}</span>
                </span>
                <span class="mt-1 text-xl font-semibold text-[var(--nb-text-primary)]">{{ $orderStatusCounts[$status->value] ?? 0 }}</span>
            </button>
        @endforeach
    </div>

    <x-admin.card :padding="false">
        @if ($orders->isEmpty())
            <x-admin.empty-state
                icon="receipt_long"
                title="No orders found"
                description="No orders match the current filters."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Order</th>
                            <th class="px-4 py-3">Customer</th>
                            <th class="px-4 py-3">Payable</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Payment</th>
                            <th class="px-4 py-3">Delivery</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($orders as $order)
                            <tr class="hover:bg-[var(--nb-surface-muted)]">
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">
                                    <a href="{{ route('admin.orders.show', $order) }}" class="text-[var(--nb-brand-secondary)] hover:underline whitespace-nowrap">
                                        {{ $order->order_code }}
                                    </a>
                                    @if ($order->is_subscription)
                                        <span class="ml-1 inline-flex items-center rounded-full bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-800 whitespace-nowrap">Sub</span>
                                    @endif
                                    <div class="text-xs text-[var(--nb-text-secondary)]">
                                        {{ $order->scheduled_delivery_date?->format('d M Y') ?? 'Unscheduled' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $order->customerProfile?->user?->name ?? 'Customer' }}</div>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">{{ $order->serviceArea?->area?->name }}</div>
                                </td>
                                <td class="px-4 py-3 font-semibold text-[var(--nb-text-primary)]">
                                    ₹{{ number_format($order->payable_amount_paise / 100, 2) }}
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$order->order_status->badgeColor()">{{ $order->order_status->label() }}</x-admin.badge>
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$order->payment_status->badgeColor()">{{ $order->payment_status->label() }}</x-admin.badge>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($order->assignedStore && $order->assignedDeliveryPartner)
                                        @php
                                            $isIndepPartner = $order->assignedDeliveryPartner->activeStoreLink === null;
                                            $partnerLabel = $order->assignedDeliveryPartner->user?->name ?? $order->assignedDeliveryPartner->partner_code;
                                        @endphp
                                        @if ($isIndepPartner)
                                            <div class="space-y-0.5 text-xs">
                                                <div>
                                                    <button
                                                        type="button"
                                                        wire:click="inspectStore({{ $order->id }})"
                                                        class="font-semibold text-[var(--nb-brand-secondary)] hover:underline cursor-pointer text-left"
                                                    >
                                                        {{ $order->assignedStore->name }}
                                                    </button>
                                                    <span class="text-[var(--nb-text-secondary)]">(Fulfillment)</span>
                                                </div>
                                                <div>
                                                    <button
                                                        type="button"
                                                        wire:click="inspectPartner({{ $order->id }})"
                                                        class="font-semibold text-[var(--nb-brand-secondary)] hover:underline cursor-pointer text-left"
                                                    >
                                                        {{ $partnerLabel }}
                                                    </button>
                                                    <span class="text-[var(--nb-text-secondary)]">(Independent Partner)</span>
                                                </div>
                                            </div>
                                        @else
                                            <div class="flex flex-wrap items-center gap-1 text-xs">
                                                <button
                                                    type="button"
                                                    wire:click="inspectStore({{ $order->id }})"
                                                    class="font-semibold text-[var(--nb-brand-secondary)] hover:underline cursor-pointer text-left"
                                                >
                                                    {{ $order->assignedStore->name }}
                                                </button>
                                                <span class="text-[var(--nb-text-secondary)]" aria-hidden="true">→</span>
                                                <button
                                                    type="button"
                                                    wire:click="inspectPartner({{ $order->id }})"
                                                    class="font-semibold text-[var(--nb-brand-secondary)] hover:underline cursor-pointer text-left"
                                                >
                                                    {{ $partnerLabel }}
                                                </button>
                                            </div>
                                        @endif
                                    @elseif ($order->assignedStore)
                                        <div class="text-xs">
                                            <button
                                                type="button"
                                                wire:click="inspectStore({{ $order->id }})"
                                                class="font-semibold text-[var(--nb-brand-secondary)] hover:underline cursor-pointer text-left"
                                            >
                                                {{ $order->assignedStore->name }}
                                            </button>
                                        </div>
                                    @elseif ($order->assignedDeliveryPartner)
                                        <div class="text-xs">
                                            <button
                                                type="button"
                                                wire:click="inspectPartner({{ $order->id }})"
                                                class="font-semibold text-[var(--nb-brand-secondary)] hover:underline cursor-pointer text-left"
                                            >
                                                {{ $order->assignedDeliveryPartner->user?->name ?? $order->assignedDeliveryPartner->partner_code }}
                                            </button>
                                        </div>
                                    @else
                                        <div class="text-xs">
                                            <span class="font-semibold text-danger">Unassigned</span>
                                        </div>
                                    @endif
                                    <div class="mt-1">
                                        <x-admin.badge :variant="$order->delivery_status->badgeColor()">{{ $order->delivery_status->label() }}</x-admin.badge>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <x-admin.button href="{{ route('admin.orders.show', $order) }}" variant="primary" size="sm">
                                        Manage
                                    </x-admin.button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($orders->hasPages())
                <div class="border-t border-[var(--nb-border)] px-[18px] py-[14px]">
                    {{ $orders->links() }}
                </div>
            @endif
        @endif
    </x-admin.card>

    {{-- Automatic Order Assignment Settings Modal --}}
    <x-admin.modal name="auto-assign-settings-modal" title="Automatic Order Assignment" maxWidth="3xl">
        <p class="mb-4 text-sm text-[var(--nb-text-secondary)]">
            Global master settings applied when future eligible orders enter payment confirmation.
        </p>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            {{-- Automatically Assign Store --}}
            <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4">
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm font-semibold text-[var(--nb-text-primary)]">Automatically Assign Store</span>
                        <x-admin.badge :variant="$autoAssignStoreEnabled ? 'success' : 'neutral'">
                            {{ $autoAssignStoreEnabled ? 'Enabled' : 'Disabled' }}
                        </x-admin.badge>
                    </div>
                    <p class="text-xs text-[var(--nb-text-secondary)]">
                        Automatically selects an eligible active store covering the order's service area at confirmation.
                    </p>
                </div>

                <button
                    type="button"
                    role="switch"
                    aria-checked="{{ $autoAssignStoreEnabled ? 'true' : 'false' }}"
                    aria-label="Automatically Assign Store"
                    wire:click="toggleAutoAssignStore"
                    wire:loading.attr="disabled"
                    wire:target="toggleAutoAssignStore"
                    @cannot('settings.update') disabled @endcannot
                    class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 {{ $autoAssignStoreEnabled ? 'bg-[var(--nb-brand-secondary)]' : 'bg-[var(--nb-text-muted)]/40' }}"
                >
                    <span class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-[var(--nb-surface)] shadow-sm transition duration-200 {{ $autoAssignStoreEnabled ? 'translate-x-5' : 'translate-x-0' }}"></span>
                </button>
            </div>

            {{-- Automatically Assign Independent Delivery Partner --}}
            <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4">
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm font-semibold text-[var(--nb-text-primary)]">Automatically Assign Independent Delivery Partner</span>
                        <x-admin.badge :variant="$autoAssignDeliveryPartnerEnabled ? 'success' : 'neutral'">
                            {{ $autoAssignDeliveryPartnerEnabled ? 'Enabled' : 'Disabled' }}
                        </x-admin.badge>
                    </div>
                    <p class="text-xs text-[var(--nb-text-secondary)]">
                        Mutually exclusive with Store mode. Selects an eligible independent partner and a fulfillment store serving the same area.
                    </p>
                </div>

                <button
                    type="button"
                    role="switch"
                    aria-checked="{{ $autoAssignDeliveryPartnerEnabled ? 'true' : 'false' }}"
                    aria-label="Automatically Assign Independent Delivery Partner"
                    wire:click="toggleAutoAssignDeliveryPartner"
                    wire:loading.attr="disabled"
                    wire:target="toggleAutoAssignDeliveryPartner"
                    @cannot('settings.update') disabled @endcannot
                    class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 {{ $autoAssignDeliveryPartnerEnabled ? 'bg-[var(--nb-brand-secondary)]' : 'bg-[var(--nb-text-muted)]/40' }}"
                >
                    <span class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-[var(--nb-surface)] shadow-sm transition duration-200 {{ $autoAssignDeliveryPartnerEnabled ? 'translate-x-5' : 'translate-x-0' }}"></span>
                </button>
            </div>
        </div>

        <div class="mt-4 space-y-1 text-xs text-[var(--nb-text-secondary)]">
            <p><strong>Store mode:</strong> selects a store and follows that store's Automatic/Manual partner-selection mode.</p>
            <p><strong>Independent Partner mode:</strong> selects an independent partner and a fulfillment store serving the same area.</p>
            <p><strong>Manual mode:</strong> when both modes are disabled, assignments are handled manually.</p>
        </div>

        <div wire:loading wire:target="toggleAutoAssignStore,toggleAutoAssignDeliveryPartner" class="mt-2 text-xs text-[var(--nb-text-secondary)]">
            Saving automatic assignment setting...
        </div>
    </x-admin.modal>

    {{-- Store Details Modal --}}
    <x-admin.modal name="order-store-details-modal" title="Store Details" maxWidth="xl">
        @if ($inspectedStore !== null)
            <div class="space-y-5 text-sm">
                <div>
                    <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">Store Information</h4>
                    <div class="grid grid-cols-1 gap-3 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4 sm:grid-cols-2">
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Store Name & Code</div>
                            <div class="font-semibold text-[var(--nb-text-primary)]">{{ $inspectedStore['name'] }} ({{ $inspectedStore['store_code'] }})</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Status</div>
                            <x-admin.badge :variant="$inspectedStore['is_active'] ? 'success' : 'danger'">
                                {{ $inspectedStore['is_active'] ? 'Active' : 'Inactive' }}
                            </x-admin.badge>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Contact</div>
                            <div class="text-[var(--nb-text-primary)]">
                                {{ $inspectedStore['contact_person'] }} • {{ $inspectedStore['mobile_number'] }}
                                @if (! empty($inspectedStore['email']))
                                    <div class="text-xs text-[var(--nb-text-secondary)]">{{ $inspectedStore['email'] }}</div>
                                @endif
                            </div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Assigned Store Manager</div>
                            <div class="text-[var(--nb-text-primary)]">
                                {{ ! empty($inspectedStore['managers']) ? implode(', ', $inspectedStore['managers']) : 'No manager assigned' }}
                            </div>
                        </div>
                        <div class="sm:col-span-2">
                            <div class="text-xs text-[var(--nb-text-secondary)]">Address</div>
                            <div class="text-[var(--nb-text-primary)]">{{ $inspectedStore['address'] ?: 'N/A' }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Partner Selection Mode</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">{{ $inspectedStore['partner_assignment_mode'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Store Auto-Assignment</div>
                            <x-admin.badge :variant="$inspectedStore['auto_assign_enabled'] ? 'success' : 'neutral'">
                                {{ $inspectedStore['auto_assign_enabled'] ? 'Enabled' : 'Disabled' }}
                            </x-admin.badge>
                        </div>
                        <div class="sm:col-span-2">
                            <div class="text-xs text-[var(--nb-text-secondary)]">Active Service Areas</div>
                            @if (! empty($inspectedStore['service_areas']))
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    @foreach ($inspectedStore['service_areas'] as $sa)
                                        <x-admin.badge variant="neutral">{{ $sa }}</x-admin.badge>
                                    @endforeach
                                </div>
                            @else
                                <div class="text-xs text-[var(--nb-text-secondary)]">No active service areas</div>
                            @endif
                        </div>
                    </div>
                </div>

                <div>
                    <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">Related Order Information</h4>
                    <div class="grid grid-cols-2 gap-3 rounded-xl border border-[var(--nb-border)] p-4 sm:grid-cols-3">
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Order Code</div>
                            <div class="font-semibold text-[var(--nb-text-primary)]">{{ $inspectedStore['order']['order_code'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Customer</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">{{ $inspectedStore['order']['customer_name'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Payable Amount</div>
                            <div class="font-semibold text-[var(--nb-text-primary)]">{{ $inspectedStore['order']['payable_amount'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Order Status</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">{{ $inspectedStore['order']['order_status'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Payment Status</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">{{ $inspectedStore['order']['payment_status'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Delivery Status</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">{{ $inspectedStore['order']['delivery_status'] }}</div>
                        </div>
                        <div class="col-span-2 sm:col-span-3">
                            <div class="text-xs text-[var(--nb-text-secondary)]">Assigned Delivery Partner</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">{{ $inspectedStore['order']['assigned_partner'] }}</div>
                        </div>
                    </div>
                </div>

                @if (! empty($inspectedStore['other_orders']))
                    <div>
                        <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">Other Assigned Orders</h4>
                        <div class="divide-y divide-[var(--nb-border)] rounded-xl border border-[var(--nb-border)]">
                            @foreach ($inspectedStore['other_orders'] as $other)
                                <div class="flex items-center justify-between px-3 py-2 text-xs">
                                    <span class="font-semibold text-[var(--nb-text-primary)]">{{ $other['order_code'] }}</span>
                                    <span class="text-[var(--nb-text-secondary)]">{{ $other['order_status'] }} • {{ $other['delivery_status'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif

        <x-slot:footer>
            <x-admin.button type="button" variant="secondary" size="sm" wire:click="closeDetailsModal">Close</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>

    {{-- Delivery Partner Details Modal --}}
    <x-admin.modal name="order-partner-details-modal" title="Delivery Partner Details" maxWidth="xl">
        @if ($inspectedPartner !== null)
            <div class="space-y-5 text-sm">
                <div>
                    <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">Partner Information</h4>
                    <div class="grid grid-cols-1 gap-3 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4 sm:grid-cols-2">
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Partner Name & Code</div>
                            <div class="font-semibold text-[var(--nb-text-primary)]">{{ $inspectedPartner['name'] }} ({{ $inspectedPartner['partner_code'] }})</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Contact Number</div>
                            <div class="text-[var(--nb-text-primary)]">{{ $inspectedPartner['mobile_number'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Profile Status</div>
                            <x-admin.badge :variant="$inspectedPartner['is_active'] ? 'success' : 'danger'">
                                {{ $inspectedPartner['is_active'] ? 'Active' : 'Inactive' }}
                            </x-admin.badge>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Availability</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">{{ $inspectedPartner['availability_status'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Linked Store</div>
                            <div class="text-[var(--nb-text-primary)]">
                                {{ $inspectedPartner['linked_store'] ?? 'Independent Partner — Not Linked to a Store' }}
                            </div>
                        </div>
                        @if ($inspectedPartner['auto_assign_enabled'] !== null)
                            <div>
                                <div class="text-xs text-[var(--nb-text-secondary)]">Independent Auto-Assign</div>
                                <x-admin.badge :variant="$inspectedPartner['auto_assign_enabled'] ? 'success' : 'neutral'">
                                    {{ $inspectedPartner['auto_assign_enabled'] ? 'Enabled' : 'Disabled' }}
                                </x-admin.badge>
                            </div>
                        @endif
                        <div class="sm:col-span-2">
                            <div class="text-xs text-[var(--nb-text-secondary)]">Active Service Areas</div>
                            @if (! empty($inspectedPartner['service_areas']))
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    @foreach ($inspectedPartner['service_areas'] as $sa)
                                        <x-admin.badge variant="neutral">{{ $sa }}</x-admin.badge>
                                    @endforeach
                                </div>
                            @else
                                <div class="text-xs text-[var(--nb-text-secondary)]">No active service areas</div>
                            @endif
                        </div>
                    </div>
                </div>

                <div>
                    <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">Related Order Information</h4>
                    <div class="grid grid-cols-2 gap-3 rounded-xl border border-[var(--nb-border)] p-4 sm:grid-cols-3">
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Order Code</div>
                            <div class="font-semibold text-[var(--nb-text-primary)]">{{ $inspectedPartner['order']['order_code'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Customer</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">{{ $inspectedPartner['order']['customer_name'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Payable Amount</div>
                            <div class="font-semibold text-[var(--nb-text-primary)]">{{ $inspectedPartner['order']['payable_amount'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Order Status</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">{{ $inspectedPartner['order']['order_status'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Payment Status</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">{{ $inspectedPartner['order']['payment_status'] }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Delivery Status</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">{{ $inspectedPartner['order']['delivery_status'] }}</div>
                        </div>
                        <div class="col-span-2 sm:col-span-3">
                            <div class="text-xs text-[var(--nb-text-secondary)]">Assigned Fulfillment Store</div>
                            <div class="font-medium text-[var(--nb-text-primary)]">
                                {{ $inspectedPartner['order']['assigned_store'] }}
                                @if ($inspectedPartner['linked_store'] === null && $inspectedPartner['order']['assigned_store'] !== 'Unassigned')
                                    <span class="text-xs text-[var(--nb-text-secondary)]">(Fulfillment Store)</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                @if (! empty($inspectedPartner['other_orders']))
                    <div>
                        <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">Other Assigned Orders</h4>
                        <div class="divide-y divide-[var(--nb-border)] rounded-xl border border-[var(--nb-border)]">
                            @foreach ($inspectedPartner['other_orders'] as $other)
                                <div class="flex items-center justify-between px-3 py-2 text-xs">
                                    <span class="font-semibold text-[var(--nb-text-primary)]">{{ $other['order_code'] }}</span>
                                    <span class="text-[var(--nb-text-secondary)]">{{ $other['order_status'] }} • {{ $other['delivery_status'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif

        <x-slot:footer>
            <x-admin.button type="button" variant="secondary" size="sm" wire:click="closeDetailsModal">Close</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
