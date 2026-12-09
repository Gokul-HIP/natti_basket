<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="font-headline-lg text-primary">{{ $store->name }} Inventory</h1>
            <p class="font-data-mono text-body-sm text-outline">{{ $store->store_code }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.inventory.index')">All Inventory</x-admin.button>
            <x-admin.button variant="outline" icon="storefront" :href="route('admin.local-stores.show', $store)">Store Profile</x-admin.button>
        </div>
    </div>

    @if ($canAdjust)
        <div class="bg-card rounded-card border border-card-border p-5 shadow-card space-y-4">
            <h2 class="font-title-md text-primary">Quick Stock Adjustment</h2>
            <form wire:submit="adjust" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                <div>
                    <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Product</label>
                    <select wire:model="product_id" class="w-full px-3 py-2 rounded-control bg-surface border border-border-subtle text-primary">
                        <option value="">Select Product</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->sku }})</option>
                        @endforeach
                    </select>
                    @error('product_id') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Movement</label>
                    <select wire:model="movement_type" class="w-full px-3 py-2 rounded-control bg-surface border border-border-subtle text-primary">
                        @foreach ($movementOptions as $val => $label)
                            <option value="{{ $val }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Quantity</label>
                    <input type="text" wire:model="quantity" placeholder="e.g. 10" class="w-full px-3 py-2 rounded-control bg-surface border border-border-subtle text-primary font-data-mono" />
                    @error('quantity') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Reason</label>
                    <input type="text" wire:model="reason" placeholder="Reason..." class="w-full px-3 py-2 rounded-control bg-surface border border-border-subtle text-primary" />
                    @error('reason') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <x-admin.button type="submit" variant="primary">Apply</x-admin.button>
            </form>
        </div>
    @endif

    <div class="bg-card rounded-card border border-card-border p-4 shadow-card flex flex-col sm:flex-row gap-3">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search SKU or product..." class="flex-1 px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary" />
        <select wire:model.live="statusFilter" class="px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary">
            <option value="all">All Statuses</option>
            <option value="low_stock">Low Stock</option>
            <option value="out_of_stock">Out of Stock</option>
        </select>
    </div>

    <div class="bg-card rounded-card border border-card-border shadow-card overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="border-b border-border-subtle bg-surface-subtle text-outline font-label-sm uppercase tracking-wider">
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3 text-right">On Hand</th>
                    <th class="px-4 py-3 text-right">Reserved</th>
                    <th class="px-4 py-3 text-right">Available</th>
                    <th class="px-4 py-3">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border-subtle text-body-md">
                @forelse ($inventories as $inv)
                    @php $unit = $inv->product?->unit_of_measure; @endphp
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-primary">{{ $inv->product?->name }}</div>
                            <div class="font-data-mono text-body-sm text-outline">{{ $inv->product?->sku }}</div>
                        </td>
                        <td class="px-4 py-3 text-right font-data-mono">{{ \App\Support\QuantityScale::formatDisplay($inv->onHandMilli(), $unit) }}</td>
                        <td class="px-4 py-3 text-right font-data-mono">{{ \App\Support\QuantityScale::formatDisplay($inv->reservedMilli(), $unit) }}</td>
                        <td class="px-4 py-3 text-right font-data-mono font-semibold">{{ \App\Support\QuantityScale::formatDisplay($inv->availableMilli(), $unit) }}</td>
                        <td class="px-4 py-3"><x-admin.badge :variant="$inv->stockStatusBadgeVariant()">{{ $inv->stockStatusLabel() }}</x-admin.badge></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-on-surface-variant">No inventory records for this store yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $inventories->links() }}</div>
</div>
