<div class="space-y-6">
    <x-admin.page-header
        title="Create Manual Order"
        subtitle="Enter a phone, WhatsApp, or walk-in order. Minimum order value: ₹{{ number_format($minimumOrderValuePaise / 100, 2) }} (excluding delivery charges)."
    >
        <x-slot:actions>
            <x-admin.button href="{{ route('admin.orders.index') }}" variant="secondary" size="sm">Back to Orders</x-admin.button>
        </x-slot:actions>
    </x-admin.page-header>

    <form wire:submit="submit" class="space-y-6">
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                {{-- Section 1: Customer & Delivery Information --}}
                <x-admin.card title="1. Customer & Delivery Information" subtitle="Select customer, delivery address, store preference, and schedule">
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

                        <div class="md:col-span-2 space-y-3 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">Order Assignment (Optional &amp; Mutually Exclusive)</span>
                                @if ($assignmentMode === '')
                                    <x-admin.badge variant="neutral">Unassigned (Manual Later)</x-admin.badge>
                                @elseif ($assignmentMode === 'store')
                                    <x-admin.badge variant="success">Assign to Store</x-admin.badge>
                                @else
                                    <x-admin.badge variant="success">Assign to Independent Delivery Partner</x-admin.badge>
                                @endif
                            </div>

                            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                                {{-- Option A: Assign to Store --}}
                                <div class="space-y-2 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] p-3">
                                    <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold text-[var(--nb-text-primary)]">
                                        <input
                                            type="checkbox"
                                            wire:click="selectAssignmentMode('store')"
                                            x-bind:checked="$wire.assignmentMode === 'store'"
                                            @checked($assignmentMode === 'store')
                                            class="h-4 w-4 rounded border-[var(--nb-border)] text-[var(--nb-brand-secondary)]"
                                        />
                                        <span>Assign to Store</span>
                                    </label>

                                    <select
                                        wire:model.live="assignedStoreId"
                                        @disabled($assignmentMode !== 'store')
                                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)] disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        <option value="">{{ $hasServiceArea ? 'Select eligible store...' : 'Select a delivery address first...' }}</option>
                                        @foreach ($stores as $store)
                                            <option value="{{ $store->id }}">{{ $store->name }} ({{ $store->store_code }})</option>
                                        @endforeach
                                    </select>
                                    @error('assignedStoreId') <p class="text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror

                                    @if ($selectedStore !== null)
                                        <p class="text-xs text-[var(--nb-text-secondary)]">
                                            Partner Selection Mode: <strong>{{ $selectedStore->partner_assignment_mode?->label() ?? 'Manual' }}</strong>
                                        </p>
                                    @endif
                                </div>

                                {{-- Option B: Assign to Independent Delivery Partner --}}
                                <div class="space-y-2 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] p-3">
                                    <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold text-[var(--nb-text-primary)]">
                                        <input
                                            type="checkbox"
                                            wire:click="selectAssignmentMode('independent_partner')"
                                            x-bind:checked="$wire.assignmentMode === 'independent_partner'"
                                            @checked($assignmentMode === 'independent_partner')
                                            class="h-4 w-4 rounded border-[var(--nb-border)] text-[var(--nb-brand-secondary)]"
                                        />
                                        <span>Assign to Independent Delivery Partner</span>
                                    </label>

                                    <select
                                        wire:model.live="assignedPartnerId"
                                        @disabled($assignmentMode !== 'independent_partner')
                                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)] disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        <option value="">{{ $hasServiceArea ? 'Select eligible independent partner...' : 'Select a delivery address first...' }}</option>
                                        @foreach ($independentPartners as $partner)
                                            <option value="{{ $partner->id }}">{{ $partner->user?->name ?? $partner->partner_code }} ({{ $partner->partner_code }})</option>
                                        @endforeach
                                    </select>
                                    @error('assignedPartnerId') <p class="text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                                    @error('assigned_delivery_partner_id') <p class="text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror

                                    @if ($selectedPartner !== null)
                                        <div class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-2.5 text-xs space-y-1">
                                            @if ($derivedFulfillmentStore !== null)
                                                <div><span class="font-semibold text-[var(--nb-text-primary)]">Fulfillment Store:</span> {{ $derivedFulfillmentStore->name }} ({{ $derivedFulfillmentStore->store_code }})</div>
                                            @else
                                                <div class="font-semibold text-danger">No eligible active fulfillment store covers this delivery area.</div>
                                            @endif
                                            <div><span class="font-semibold text-[var(--nb-text-primary)]">Delivery Partner:</span> {{ $selectedPartner->user?->name ?? $selectedPartner->partner_code }} (Independent — {{ $selectedPartner->partner_code }})</div>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            @error('assignment_mode') <p class="text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror

                            <div class="space-y-1 text-xs text-[var(--nb-text-secondary)]">
                                <p><strong>Assign to Store:</strong> Select an active store serving the customer's area. Its configured partner-selection mode determines whether a linked delivery partner is assigned automatically or manually.</p>
                                <p><strong>Assign to Independent Delivery Partner:</strong> Select an independent delivery partner serving the customer's area. The system will also select an eligible fulfillment store covering that area. The partner does not need to be linked to the store.</p>
                                <p><strong>No assignment:</strong> The order remains unassigned for later manual assignment, subject to existing order lifecycle rules.</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Scheduled Date</label>
                                <input type="date" wire:model="scheduledDeliveryDate" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Slot</label>
                                <input type="text" wire:model="deliverySlot" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Instructions</label>
                            <textarea wire:model="deliveryInstructions" rows="2" placeholder="Gate code, call on arrival..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"></textarea>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Admin Notes</label>
                            <textarea wire:model="adminNotes" rows="2" placeholder="Internal order notes..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"></textarea>
                        </div>
                    </div>
                </x-admin.card>

                {{-- Section 2: Products --}}
                @php
                    $productMap = $products->keyBy('id');
                @endphp
                <x-admin.card title="2. Products" subtitle="Add one or more active products and quantities">
                    <div class="space-y-3">
                        @foreach ($items as $index => $row)
                            @php
                                $selectedProd = $productMap->get((int) ($row['product_id'] ?? 0));
                                $linePaise = 0;
                                if ($selectedProd !== null && is_numeric($row['quantity'] ?? null) && (float) $row['quantity'] > 0) {
                                    try {
                                        $qMilli = \App\Support\QuantityScale::parseToMilli((string) $row['quantity'], $selectedProd->unit_of_measure, 'quantity');
                                        $linePaise = intdiv(($qMilli * (int) $selectedProd->selling_price_paise) + 500, 1000);
                                    } catch (\Throwable) {}
                                }
                            @endphp
                            <div class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3">
                                <div class="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end">
                                    <div class="md:col-span-5">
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
                                    <div class="md:col-span-2">
                                        <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Quantity</label>
                                        <input type="text" wire:model.live="items.{{ $index }}.quantity" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                                        @error("items.{$index}.quantity") <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="md:col-span-3">
                                        <div class="text-xs text-[var(--nb-text-secondary)]">Unit: {{ $selectedProd ? '₹'.number_format($selectedProd->selling_price_paise / 100, 2) : '—' }}</div>
                                        <div class="text-sm font-semibold text-[var(--nb-text-primary)]">Line: ₹{{ number_format($linePaise / 100, 2) }}</div>
                                    </div>
                                    <div class="md:col-span-2 md:text-right">
                                        <x-admin.button type="button" wire:click="removeItem({{ $index }})" variant="secondary" size="sm">
                                            Remove
                                        </x-admin.button>
                                    </div>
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
            </div>

            {{-- Section 3: Order Price Summary --}}
            <div class="space-y-6">
                <x-admin.card title="3. Order Price Summary" subtitle="Minimum order value applies after discounts, excluding delivery charges">
                    <div class="space-y-4">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Discount (₹)</label>
                            <input type="text" wire:model.live="discountRupees" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                            @error('discount_paise') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Delivery Charge (₹)</label>
                            <input type="text" wire:model.live="deliveryChargeRupees" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
                        </div>

                        <div class="space-y-2 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4 text-sm">
                            <div class="flex justify-between text-[var(--nb-text-secondary)]"><span>Subtotal</span><span>₹{{ number_format($estimatedSubtotalPaise / 100, 2) }}</span></div>
                            <div class="flex justify-between text-[var(--nb-text-secondary)]"><span>Discount</span><span>-₹{{ number_format((int) round(((float) ($discountRupees ?: 0)) * 100) / 100, 2) }}</span></div>
                            <div class="flex justify-between font-medium text-[var(--nb-text-primary)]"><span>Discounted Subtotal</span><span>₹{{ number_format($discountedSubtotalPaise / 100, 2) }}</span></div>
                            <div class="flex justify-between text-[var(--nb-text-secondary)]"><span>Delivery Charge</span><span>₹{{ number_format((int) round(((float) ($deliveryChargeRupees ?: 0)) * 100) / 100, 2) }}</span></div>
                            <div class="flex justify-between border-t border-[var(--nb-border)] pt-2 text-lg font-bold text-[var(--nb-text-primary)]">
                                <span>Payable Amount</span>
                                <span>₹{{ number_format($payablePaise / 100, 2) }}</span>
                            </div>
                        </div>

                        <div class="rounded-lg border border-[var(--nb-border)] p-3 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="font-medium text-[var(--nb-text-secondary)]">Minimum Order Value</span>
                                <span class="font-semibold text-[var(--nb-text-primary)]">₹{{ number_format($minimumOrderValuePaise / 100, 2) }}</span>
                            </div>
                            <div class="mt-1.5">
                                @if ($discountedSubtotalPaise >= $minimumOrderValuePaise)
                                    <x-admin.badge variant="success">Meets minimum order value</x-admin.badge>
                                @else
                                    <x-admin.badge variant="danger">Below minimum by ₹{{ number_format(($minimumOrderValuePaise - $discountedSubtotalPaise) / 100, 2) }}</x-admin.badge>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-col gap-2 pt-2">
                            <x-admin.button type="submit" variant="primary" icon="check" class="w-full">Create Order</x-admin.button>
                            <x-admin.button href="{{ route('admin.orders.index') }}" variant="secondary" class="w-full">Cancel</x-admin.button>
                        </div>
                    </div>
                </x-admin.card>
            </div>
        </div>
    </form>
</div>
