<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="font-headline-lg text-primary">Inter-Store Transfers</h1>
            <p class="text-body-sm text-on-surface-variant">Track pending, dispatched, in-transit, partially received, and reconciled store transfers.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.inventory.index')">Inventory</x-admin.button>
            @can('inventory.transfer')
                <x-admin.button variant="primary" icon="add" :href="route('admin.inventory.transfers.create')">Request Transfer</x-admin.button>
            @endcan
        </div>
    </div>

    <div class="bg-card rounded-card border border-card-border p-4 shadow-card flex flex-col sm:flex-row gap-3">
        <select wire:model.live="statusFilter" class="px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary">
            <option value="">All Statuses</option>
            @foreach ($statusOptions as $val => $label)
                <option value="{{ $val }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <div class="bg-card rounded-card border border-card-border shadow-card overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="border-b border-border-subtle bg-surface-subtle text-outline font-label-sm uppercase tracking-wider">
                    <th class="px-4 py-3">Transfer</th>
                    <th class="px-4 py-3">Route</th>
                    <th class="px-4 py-3">Items</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Requested</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border-subtle text-body-md">
                @forelse ($transfers as $transfer)
                    <tr>
                        <td class="px-4 py-3 font-data-mono font-semibold text-secondary">{{ $transfer->transfer_code }}</td>
                        <td class="px-4 py-3">
                            <span class="font-semibold text-primary">{{ $transfer->fromStore?->name }}</span>
                            <span class="text-outline mx-1">→</span>
                            <span class="font-semibold text-primary">{{ $transfer->toStore?->name }}</span>
                        </td>
                        <td class="px-4 py-3 font-data-mono">{{ $transfer->items->count() }}</td>
                        <td class="px-4 py-3">
                            <x-admin.badge :variant="$transfer->status?->badgeVariant() ?? 'neutral'">{{ $transfer->status?->label() }}</x-admin.badge>
                        </td>
                        <td class="px-4 py-3 text-body-sm text-outline">{{ $transfer->created_at?->format('d M Y H:i') }}</td>
                        <td class="px-4 py-3 text-right">
                            <x-admin.button size="sm" variant="outline" :href="route('admin.inventory.transfers.show', $transfer)">Manage</x-admin.button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-on-surface-variant">No transfers found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $transfers->links() }}</div>
</div>
