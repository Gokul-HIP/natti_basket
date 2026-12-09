<div class="space-y-6 max-w-4xl">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="font-headline-lg text-primary">Request Stock Transfer</h1>
            <p class="text-body-sm text-on-surface-variant">Create an inter-store stock transfer request for approval and dispatch.</p>
        </div>
        <x-admin.button variant="outline" icon="arrow_back" :href="route('admin.inventory.transfers')">All Transfers</x-admin.button>
    </div>

    <form wire:submit="submit" class="bg-card rounded-card border border-card-border p-6 shadow-card space-y-5">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">From Store</label>
                <select wire:model="from_store_id" class="w-full px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary">
                    <option value="">Select Source Store</option>
                    @foreach ($fromStores as $store)
                        <option value="{{ $store->id }}">{{ $store->name }} ({{ $store->store_code }})</option>
                    @endforeach
                </select>
                @error('from_store_id') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">To Store</label>
                <select wire:model="to_store_id" class="w-full px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary">
                    <option value="">Select Destination Store</option>
                    @foreach ($allStores as $store)
                        <option value="{{ $store->id }}">{{ $store->name }} ({{ $store->store_code }})</option>
                    @endforeach
                </select>
                @error('to_store_id') <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <span class="font-label-sm uppercase tracking-wider text-outline font-bold">Transfer Items</span>
                <x-admin.button type="button" size="sm" variant="outline" icon="add" wire:click="addLine">Add Item</x-admin.button>
            </div>

            @foreach ($items as $idx => $line)
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-start p-3 rounded-control bg-surface-subtle border border-border-subtle">
                    <div class="sm:col-span-7">
                        <select wire:model="items.{{ $idx }}.product_id" class="w-full px-3 py-2 rounded-control bg-surface border border-border-subtle text-primary">
                            <option value="">Select Product</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->sku }} • {{ $product->unit_of_measure->shortLabel() }})</option>
                            @endforeach
                        </select>
                        @error("items.{$idx}.product_id") <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-3">
                        <input type="text" wire:model="items.{{ $idx }}.quantity" placeholder="Qty" class="w-full px-3 py-2 rounded-control bg-surface border border-border-subtle text-primary font-data-mono" />
                        @error("items.{$idx}.quantity") <p class="text-error text-body-sm mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2 flex justify-end">
                        <x-admin.button type="button" size="sm" variant="outline" wire:click="removeLine({{ $idx }})">Remove</x-admin.button>
                    </div>
                </div>
            @endforeach
            @error('items') <p class="text-error text-body-sm">{{ $message }}</p> @enderror
        </div>

        <div>
            <label class="font-label-sm uppercase tracking-wider text-outline font-bold block mb-1">Notes (Optional)</label>
            <textarea wire:model="notes" rows="2" class="w-full px-3.5 py-2 rounded-control bg-surface border border-border-subtle text-primary"></textarea>
        </div>

        <div class="flex justify-end gap-2">
            <x-admin.button variant="outline" :href="route('admin.inventory.transfers')">Cancel</x-admin.button>
            <x-admin.button type="submit" variant="primary">Submit Transfer Request</x-admin.button>
        </div>
    </form>
</div>
