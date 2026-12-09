<div class="space-y-6">
    <x-admin.page-header
        title="Assigned Deliveries"
        subtitle="Orders assigned to your delivery partner profile."
    />

    <x-admin.card :padding="false">
        @if ($orders->isEmpty())
            <x-admin.empty-state icon="local_shipping" title="No assigned deliveries" description="You have no assigned orders right now." />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Order</th>
                            <th class="px-4 py-3">Store</th>
                            <th class="px-4 py-3">Area</th>
                            <th class="px-4 py-3">Delivery Status</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($orders as $order)
                            <tr>
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">{{ $order->order_code }}</td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ $order->assignedStore?->name }}</td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ $order->serviceArea?->area?->name }}</td>
                                <td class="px-4 py-3"><x-admin.badge :variant="$order->delivery_status->badgeColor()">{{ $order->delivery_status->label() }}</x-admin.badge></td>
                                <td class="px-4 py-3 text-right">
                                    <x-admin.button href="{{ route('admin.partner.deliveries.show', $order->id) }}" variant="secondary" size="sm">Open</x-admin.button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin.card>
</div>
