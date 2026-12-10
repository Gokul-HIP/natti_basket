<div class="space-y-6">
    <x-admin.page-header
        title="Orders"
        subtitle="Manage customer orders, sandbox payments, store & partner assignments, fulfillment, and returns."
    >
        <x-slot:actions>
            @can('orders.create')
                <x-admin.button href="{{ route('admin.orders.create') }}" variant="primary" icon="add_shopping_cart">
                    Create Manual Order
                </x-admin.button>
            @endcan
        </x-slot:actions>
    </x-admin.page-header>

    @if (session('status'))
        <x-admin.alert variant="success">{{ session('status') }}</x-admin.alert>
    @endif

    @if (session('error'))
        <x-admin.alert variant="danger">{{ session('error') }}</x-admin.alert>
    @endif

    {{-- Global Automatic Order Assignment Master Controls --}}
    <x-admin.card title="Automatic Order Assignment" subtitle="Global master settings applied when future eligible orders enter payment confirmation">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            {{-- Automatically Assign Store --}}
            <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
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

            {{-- Automatically Assign Delivery Partner --}}
            <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold text-[var(--nb-text-primary)]">Automatically Assign Delivery Partner</span>
                        <x-admin.badge :variant="$autoAssignDeliveryPartnerEnabled ? 'success' : 'neutral'">
                            {{ $autoAssignDeliveryPartnerEnabled ? 'Enabled' : 'Disabled' }}
                        </x-admin.badge>
                    </div>
                    <p class="text-xs text-[var(--nb-text-secondary)]">
                        Automatically assigns an eligible partner (respecting store partner-selection mode and independent coverage rules).
                    </p>
                </div>

                <button
                    type="button"
                    role="switch"
                    aria-checked="{{ $autoAssignDeliveryPartnerEnabled ? 'true' : 'false' }}"
                    aria-label="Automatically Assign Delivery Partner"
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
        <div wire:loading wire:target="toggleAutoAssignStore,toggleAutoAssignDeliveryPartner" class="mt-2 text-xs text-[var(--nb-text-secondary)]">
            Saving automatic assignment setting...
        </div>
    </x-admin.card>

    <x-admin.card>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Order code, customer, phone..."
                    class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Order Status</label>
                <select wire:model.live="orderStatus" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Order Statuses</option>
                    @foreach ($orderStatusOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Payment Status</label>
                <select wire:model.live="paymentStatus" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Payment Statuses</option>
                    @foreach ($paymentStatusOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Status</label>
                <select wire:model.live="deliveryStatus" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Delivery Statuses</option>
                    @foreach ($deliveryStatusOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-admin.card>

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
                            <th class="px-4 py-3">Store / Partner</th>
                            <th class="px-4 py-3">Payable</th>
                            <th class="px-4 py-3">Order</th>
                            <th class="px-4 py-3">Payment</th>
                            <th class="px-4 py-3">Delivery</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($orders as $order)
                            <tr class="hover:bg-[var(--nb-surface-muted)]">
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">
                                    <a href="{{ route('admin.orders.show', $order) }}" class="text-[var(--nb-primary)] hover:underline">
                                        {{ $order->order_code }}
                                    </a>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">
                                        {{ $order->scheduled_delivery_date?->format('d M Y') ?? 'Unscheduled' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $order->customerProfile?->user?->name ?? 'Customer' }}</div>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">{{ $order->serviceArea?->area?->name }}</div>
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--nb-text-secondary)]">
                                    <div>Store: {{ $order->assignedStore?->name ?? 'Unassigned' }}</div>
                                    <div>Partner: {{ $order->assignedDeliveryPartner?->user?->name ?? 'Unassigned' }}</div>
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
                                    <x-admin.badge :variant="$order->delivery_status->badgeColor()">{{ $order->delivery_status->label() }}</x-admin.badge>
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
            <div class="border-t border-[var(--nb-border)] px-4 py-3">
                {{ $orders->links() }}
            </div>
        @endif
    </x-admin.card>
</div>
