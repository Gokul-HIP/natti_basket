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
                                    <x-admin.button href="{{ route('admin.orders.show', $order) }}" variant="secondary" size="sm">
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
