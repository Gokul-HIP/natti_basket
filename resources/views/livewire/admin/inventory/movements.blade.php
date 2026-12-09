<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="font-headline-lg text-primary">Stock Movement Ledger</h1>
            <p class="text-body-sm text-on-surface-variant">Immutable audit trail of every stock addition, deduction, adjustment, and transfer movement.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.inventory.index')">Inventory</x-admin.button>
            <x-admin.button variant="outline" icon="download" wire:click="exportCsv">Export CSV</x-admin.button>
        </div>
    </div>

    <div class="bg-card rounded-card border border-card-border p-4 shadow-card grid grid-cols-1 sm:grid-cols-3 gap-3">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search product or SKU..." class="px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary" />
        <select wire:model.live="storeFilter" class="px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary">
            <option value="">All Accessible Stores</option>
            @foreach ($stores as $store)
                <option value="{{ $store->id }}">{{ $store->name }} ({{ $store->store_code }})</option>
            @endforeach
        </select>
        <select wire:model.live="typeFilter" class="px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary">
            <option value="">All Movement Types</option>
            @foreach ($typeOptions as $val => $label)
                <option value="{{ $val }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <div class="bg-card rounded-card border border-card-border shadow-card overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="border-b border-border-subtle bg-surface-subtle text-outline font-label-sm uppercase tracking-wider">
                    <th class="px-4 py-3">Timestamp</th>
                    <th class="px-4 py-3">Store</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3 text-right">Delta</th>
                    <th class="px-4 py-3 text-right">Before → After</th>
                    <th class="px-4 py-3">Reason / Actor</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border-subtle text-body-md">
                @forelse ($movements as $m)
                    <tr>
                        <td class="px-4 py-3 font-data-mono text-body-sm text-outline">{{ $m->created_at?->format('d M Y H:i') }}</td>
                        <td class="px-4 py-3 font-data-mono text-body-sm">{{ $m->localStore?->store_code }}</td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-primary">{{ $m->product?->name }}</div>
                            <div class="font-data-mono text-body-sm text-outline">{{ $m->product?->sku }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <x-admin.badge :variant="$m->movement_type?->badgeVariant() ?? 'neutral'">{{ $m->movement_type?->label() }}</x-admin.badge>
                        </td>
                        <td class="px-4 py-3 text-right font-data-mono font-semibold">{{ $m->quantity_delta }}</td>
                        <td class="px-4 py-3 text-right font-data-mono text-body-sm">{{ $m->balance_before }} → {{ $m->balance_after }}</td>
                        <td class="px-4 py-3">
                            <div class="text-primary">{{ $m->reason }}</div>
                            <div class="text-body-sm text-outline">{{ $m->creator?->name ?? 'System' }}</div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-on-surface-variant">No movements recorded yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $movements->links() }}</div>
</div>
