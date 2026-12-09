<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="font-headline-lg text-primary">Inventory Management</h1>
            <p class="text-body-sm text-on-surface-variant">Store-wise stock balances, low-stock alerts, and inter-store transfer oversight.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-admin.button variant="outline" icon="history" :href="route('admin.inventory.movements')">Movements</x-admin.button>
            <x-admin.button variant="outline" icon="swap_horiz" :href="route('admin.inventory.transfers')">Transfers</x-admin.button>
            <x-admin.button variant="outline" icon="download" wire:click="exportCsv">Export CSV</x-admin.button>
            @if ($canAdjustAny)
                <x-admin.button variant="primary" icon="add" wire:click="openAdjustModal">Adjust Stock</x-admin.button>
            @endif
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-card rounded-card border border-card-border p-4 shadow-card">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Store SKU Records</span>
            <div class="font-headline-lg text-primary mt-1 font-data-mono">{{ $totalSkus }}</div>
        </div>
        <div class="bg-card rounded-card border border-card-border p-4 shadow-card">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Low Stock Alerts</span>
            <div class="font-headline-lg text-warning mt-1 font-data-mono">{{ $lowStockCount }}</div>
        </div>
        <div class="bg-card rounded-card border border-card-border p-4 shadow-card">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Out of Stock</span>
            <div class="font-headline-lg text-error mt-1 font-data-mono">{{ $outOfStockCount }}</div>
        </div>
        <div class="bg-card rounded-card border border-card-border p-4 shadow-card">
            <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Active Transfers</span>
            <div class="font-headline-lg text-secondary mt-1 font-data-mono">{{ $pendingTransfersCount }}</div>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-card rounded-card border border-card-border p-4 shadow-card grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search product or SKU..." class="px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-body-md text-primary" />
        <select wire:model.live="storeFilter" class="px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-body-md text-primary">
            <option value="">All Accessible Stores</option>
            @foreach ($stores as $store)
                <option value="{{ $store->id }}">{{ $store->name }} ({{ $store->store_code }})</option>
            @endforeach
        </select>
        <select wire:model.live="categoryFilter" class="px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-body-md text-primary">
            <option value="">All Categories</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}">{{ $category->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="statusFilter" class="px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-body-md text-primary">
            <option value="all">All Stock Statuses</option>
            <option value="low_stock">Low Stock</option>
            <option value="out_of_stock">Out of Stock</option>
            <option value="inactive">Inactive Store SKUs</option>
        </select>
    </div>

    <!-- Table -->
    <div class="bg-card rounded-card border border-card-border shadow-card overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="border-b border-border-subtle bg-surface-subtle text-outline font-label-sm uppercase tracking-wider">
                    <th class="px-4 py-3">Store</th>
                    <th class="px-4 py-3">Product / Pack</th>
                    <th class="px-4 py-3 text-right">On Hand</th>
                    <th class="px-4 py-3 text-right">Reserved</th>
                    <th class="px-4 py-3 text-right">Available</th>
                    <th class="px-4 py-3 text-right">Threshold</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border-subtle text-body-md">
                @forelse ($inventories as $inv)
                    @php
                        $unit = $inv->product?->unit_of_measure;
                        $packLabel = $inv->product ? \App\Support\QuantityScale::formatDisplay(\App\Support\QuantityScale::fromDb($inv->product->unit_quantity), $unit).' '.$unit?->shortLabel() : '';
                    @endphp
                    <tr class="hover:bg-surface-subtle/60">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.inventory.store', $inv->localStore) }}" class="font-semibold text-secondary hover:underline">{{ $inv->localStore?->name }}</a>
                            <div class="font-data-mono text-body-sm text-outline">{{ $inv->localStore?->store_code }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-primary">{{ $inv->product?->name }}</div>
                            <div class="font-data-mono text-body-sm text-outline">{{ $inv->product?->sku }} • {{ $packLabel }}</div>
                        </td>
                        <td class="px-4 py-3 text-right font-data-mono text-primary">{{ \App\Support\QuantityScale::formatDisplay($inv->onHandMilli(), $unit) }}</td>
                        <td class="px-4 py-3 text-right font-data-mono text-on-surface-variant">{{ \App\Support\QuantityScale::formatDisplay($inv->reservedMilli(), $unit) }}</td>
                        <td class="px-4 py-3 text-right font-data-mono font-semibold text-primary">{{ \App\Support\QuantityScale::formatDisplay($inv->availableMilli(), $unit) }}</td>
                        <td class="px-4 py-3 text-right font-data-mono text-outline">{{ $inv->thresholdMilli() !== null ? \App\Support\QuantityScale::formatDisplay($inv->thresholdMilli(), $unit) : '—' }}</td>
                        <td class="px-4 py-3">
                            <x-admin.badge :variant="$inv->stockStatusBadgeVariant()">{{ $inv->stockStatusLabel() }}</x-admin.badge>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @can('adjustStore', [\App\Models\StoreInventory::class, $inv->localStore])
                                <x-admin.button size="sm" variant="outline" wire:click="openAdjustModal({{ $inv->local_store_id }}, {{ $inv->product_id }})">Adjust</x-admin.button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-on-surface-variant">No store inventory records match the current filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $inventories->links() }}</div>

    <!-- Adjust Modal -->
    @if ($showAdjustModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="bg-card rounded-card border border-card-border shadow-card w-full max-w-lg p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="font-title-lg text-primary">Adjust Store Stock</h2>
                    <button type="button" wire:click="$set('showAdjustModal', false)" class="text-outline hover:text-primary">&times;</button>
                </div>

                <form wire:submit="saveAdjustment" class="space-y-4">
                    <div>
                        <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Local Store</label>
                        <select wire:model.live="adjust_store_id" class="w-full px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary">
                            <option value="">Select Store</option>
                            @foreach ($stores as $store)
                                <option value="{{ $store->id }}">{{ $store->name }} ({{ $store->store_code }})</option>
                            @endforeach
                        </select>
                        @error('adjust_store_id') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Product</label>
                        <select wire:model.live="adjust_product_id" class="w-full px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary">
                            <option value="">Select Product</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->sku }} • {{ \App\Support\QuantityScale::formatDisplay(\App\Support\QuantityScale::fromDb($product->unit_quantity), $product->unit_of_measure) }} {{ $product->unit_of_measure->shortLabel() }})</option>
                            @endforeach
                        </select>
                        @error('adjust_product_id') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Movement Type</label>
                            <select wire:model="adjust_movement_type" class="w-full px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary">
                                @foreach ($movementOptions as $val => $label)
                                    <option value="{{ $val }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('adjust_movement_type') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Quantity (Optional if updating threshold)</label>
                            <input type="text" wire:model="adjust_quantity" placeholder="e.g. 25 or 2.500" class="w-full px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary font-data-mono" />
                            @error('adjust_quantity') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Reason</label>
                        <select wire:model="adjust_reason_preset" class="w-full px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary">
                            <option value="">Select Reason</option>
                            @foreach ($reasonPresets as $preset)
                                <option value="{{ $preset }}">{{ $preset }}</option>
                            @endforeach
                        </select>
                        @error('adjust_reason_preset') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Explanatory Notes (Required for Other)</label>
                        <input type="text" wire:model="adjust_notes" placeholder="Optional details or batch reference..." class="w-full px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary" />
                        @error('adjust_notes') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="p-3 rounded-control bg-surface-subtle border border-border-subtle space-y-2">
                        <div class="flex items-center justify-between text-body-sm">
                            <label class="font-label-sm uppercase tracking-wider text-outline font-bold">Low Stock Threshold</label>
                            <span class="text-outline">Current: <span class="font-data-mono text-primary">{{ $currentThresholdDisplay }}</span></span>
                        </div>
                        <input type="text" wire:model="adjust_threshold" placeholder="Leave blank to clear threshold" class="w-full px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary font-data-mono" />
                        <p class="text-body-sm text-outline">Saved independently without changing physical stock.</p>
                        @error('adjust_threshold') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <x-admin.button type="button" variant="outline" wire:click="$set('showAdjustModal', false)">Cancel</x-admin.button>
                        <x-admin.button type="submit" variant="primary">Save Changes</x-admin.button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
