<div class="space-y-6">
    <x-admin.page-header
        title="Create Manual Order"
        subtitle="Enter a phone, WhatsApp, or walk-in order. Minimum discounted product subtotal: ₹1,000.00."
    />

    <form wire:submit="submit" class="space-y-6">
        <x-admin.card title="Customer & Delivery Details">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Customer</label>
                    <select wire:model.live="customerProfileId" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                        <option value="">Select customer...</option>
                        @foreach ($customers as $customer)
                            @php
                                $customerName = trim((string) ($customer->user?->name ?? 'Customer'));
                                $customerMobile = trim((string) ($customer->user?->mobile_number ?? ''));
                            @endphp
                            <option value="{{ $customer->id }}">{{ $customerMobile !== '' ? "{$customerName} ({$customerMobile})" : $customerName }}</option>
                        @endforeach
                    </select>
                    @error('customerProfileId') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Address</label>
                    <select wire:model.live="customerAddressId" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                        <option value="">Select address...</option>
                        @foreach ($addresses as $address)
                            <option value="{{ $address->id }}">
                                {{ $address->label }} — {{ $address->address_line_1 }} ({{ $address->serviceArea?->area?->name ?? 'Unlinked' }})
                            </option>
                        @endforeach
                    </select>
                    @error('customerAddressId') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Assigned Store (Optional — auto-assigns if blank)</label>
                    <select wire:model="assignedStoreId" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                        <option value="">Auto-assign eligible store</option>
                        @foreach ($stores as $store)
                            <option value="{{ $store->id }}">{{ $store->name }} ({{ $store->store_code }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Scheduled Date</label>
                        <input type="date" wire:model="scheduledDeliveryDate" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Slot</label>
                        <input type="text" wire:model="deliverySlot" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                    </div>
                </div>
            </div>

            <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Instructions</label>
                    <textarea wire:model="deliveryInstructions" rows="2" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"></textarea>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Admin Notes</label>
                    <textarea wire:model="adminNotes" rows="2" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"></textarea>
                </div>
            </div>
        </x-admin.card>

        <x-admin.card title="Order Items">
            <div class="space-y-3">
                @foreach ($items as $index => $row)
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end">
                        <div class="md:col-span-7">
                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Product</label>
                            <select wire:model.live="items.{{ $index }}.product_id" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                                <option value="">Select product...</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}">
                                        {{ $product->name }} ({{ $product->unit_quantity }} {{ $product->unit_of_measure->shortLabel() }}) — ₹{{ number_format($product->selling_price_paise / 100, 2) }}
                                    </option>
                                @endforeach
                            </select>
                            @error("items.{$index}.product_id") <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                        </div>
                        <div class="md:col-span-3">
                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Quantity</label>
                            <input type="text" wire:model.live="items.{{ $index }}.quantity" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                            @error("items.{$index}.quantity") <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                        </div>
                        <div class="md:col-span-2">
                            <x-admin.button type="button" wire:click="removeItem({{ $index }})" variant="secondary" size="sm">
                                Remove
                            </x-admin.button>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4">
                <x-admin.button type="button" wire:click="addItem" variant="secondary" icon="add" size="sm">
                    Add Product Line
                </x-admin.button>
            </div>
            @error('items') <p class="mt-2 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
        </x-admin.card>

        <x-admin.card title="Pricing Summary">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Discount (₹)</label>
                    <input type="text" wire:model.live="discountRupees" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                    @error('discount_paise') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Charge (₹)</label>
                    <input type="text" wire:model.live="deliveryChargeRupees" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                </div>
                <div class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 text-sm">
                    <div class="flex justify-between"><span>Subtotal:</span><span>₹{{ number_format($estimatedSubtotalPaise / 100, 2) }}</span></div>
                    <div class="flex justify-between"><span>Discounted Subtotal:</span><span>₹{{ number_format($discountedSubtotalPaise / 100, 2) }}</span></div>
                    <div class="mt-1 flex justify-between font-bold text-[var(--nb-text-primary)]"><span>Payable:</span><span>₹{{ number_format($payablePaise / 100, 2) }}</span></div>
                    @if ($discountedSubtotalPaise < 100000)
                        <div class="mt-1 text-xs text-[var(--nb-danger)]">Minimum ₹1,000.00 discounted subtotal required.</div>
                    @endif
                </div>
            </div>
        </x-admin.card>

        <div class="flex justify-end gap-3">
            <x-admin.button href="{{ route('admin.orders.index') }}" variant="secondary">Cancel</x-admin.button>
            <x-admin.button type="submit" variant="primary" icon="check">Create Order</x-admin.button>
        </div>
    </form>
</div>
