<div class="space-y-6">
    <x-admin.page-header
        title="Delivery Management"
        subtitle="Track dispatch readiness, store & partner assignments, failed deliveries, and returns."
    />

    @if (session('status'))
        <x-admin.alert variant="success">{{ session('status') }}</x-admin.alert>
    @endif

    @if (session('error'))
        <x-admin.alert variant="danger">{{ session('error') }}</x-admin.alert>
    @endif

    <x-admin.card>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search Order Code</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="NB-ORD-..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Status</label>
                <select wire:model.live="deliveryStatus" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Delivery Statuses</option>
                    @foreach ($deliveryStatuses as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($orders->isEmpty())
            <x-admin.empty-state icon="local_shipping" title="No deliveries found" description="No orders match the selected delivery filter." />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Order</th>
                            <th class="px-4 py-3">Area</th>
                            <th class="px-4 py-3">Assigned Store</th>
                            <th class="px-4 py-3">Delivery Partner</th>
                            <th class="px-4 py-3">Delivery Status</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($orders as $order)
                            <tr>
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">{{ $order->order_code }}</td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ $order->serviceArea?->area?->name }}</td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ $order->assignedStore?->name ?? 'Unassigned' }}</td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ $order->assignedDeliveryPartner?->user?->name ?? 'Unassigned' }}</td>
                                <td class="px-4 py-3"><x-admin.badge :variant="$order->delivery_status->badgeColor()">{{ $order->delivery_status->label() }}</x-admin.badge></td>
                                <td class="px-4 py-3 text-right">
                                    @if ($isDeliveryPartner)
                                        <x-admin.button href="{{ route('admin.partner.deliveries.show', $order->id) }}" variant="secondary" size="sm">Open Order</x-admin.button>
                                    @else
                                        <x-admin.button href="{{ route('admin.orders.show', $order) }}" variant="secondary" size="sm">Open Order</x-admin.button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">{{ $orders->links() }}</div>
        @endif
    </x-admin.card>
</div>
