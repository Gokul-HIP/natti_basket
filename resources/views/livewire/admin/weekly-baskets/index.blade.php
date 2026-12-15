<div class="space-y-6">
    <x-admin.page-header
        title="Weekly Vegetable Baskets"
        subtitle="Schedule multi-product baskets with package quantities and configurable selling prices."
    >
        <x-slot:actions>
            @can('weekly-baskets.manage')
                <x-admin.button type="button" variant="primary" icon="add" wire:click="startCreate">
                    New basket
                </x-admin.button>
            @endcan
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        @if ($baskets->isEmpty())
            <x-admin.empty-state
                icon="shopping_basket"
                title="No weekly baskets yet"
                description="Create a basket, add catalogue products with packages and quantities, then set the storefront schedule."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)]">
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="px-4 py-3 font-medium">Order</th>
                            <th class="px-4 py-3 font-medium">Basket</th>
                            <th class="px-4 py-3 font-medium">Window</th>
                            <th class="px-4 py-3 font-medium">Items</th>
                            <th class="px-4 py-3 font-medium">Price</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($baskets as $basket)
                            @php
                                $isLive = $basket->isWindowOpen($now);
                                $isScheduled = $basket->is_active && $basket->starts_at > $now;
                                $isEnded = $basket->ends_at < $now;
                                if (! $basket->is_active) {
                                    $statusLabel = 'Inactive';
                                    $statusVariant = 'neutral';
                                } elseif ($isLive) {
                                    $statusLabel = 'Active';
                                    $statusVariant = 'success';
                                } elseif ($isScheduled) {
                                    $statusLabel = 'Scheduled';
                                    $statusVariant = 'new';
                                } elseif ($isEnded) {
                                    $statusLabel = 'Ended';
                                    $statusVariant = 'neutral';
                                } else {
                                    $statusLabel = 'Inactive';
                                    $statusVariant = 'neutral';
                                }
                            @endphp
                            <tr wire:key="weekly-basket-{{ $basket->id }}">
                                <td class="px-4 py-3 font-data-mono">{{ $basket->display_order }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $basket->name }}</div>
                                    @if ($basket->description)
                                        <div class="text-xs text-[var(--nb-text-secondary)] line-clamp-2">{{ $basket->description }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)] whitespace-nowrap">
                                    {{ $basket->starts_at?->timezone(config('app.timezone'))->format('j M, g:i A') }}
                                    →
                                    {{ $basket->ends_at?->timezone(config('app.timezone'))->format('j M, g:i A') }}
                                </td>
                                <td class="px-4 py-3 font-data-mono">{{ $basket->items_count }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-data-mono">₹{{ number_format(((int) $basket->selling_price_paise) / 100, 0) }}</div>
                                    @if ((int) $basket->mrp_paise > (int) $basket->selling_price_paise)
                                        <div class="text-xs text-[var(--nb-text-secondary)] line-through">₹{{ number_format(((int) $basket->mrp_paise) / 100, 0) }}</div>
                                    @endif
                                    @if ($basket->prices_manual)
                                        <div class="text-[11px] text-[var(--nb-text-muted)]">Manual price</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$statusVariant" :dot="true">{{ $statusLabel }}</x-admin.badge>
                                    @if ($basket->cart_lines_count > 0)
                                        <div class="mt-1 text-[11px] text-[var(--nb-text-muted)]">{{ $basket->cart_lines_count }} in carts</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        @can('weekly-baskets.manage')
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="startEdit({{ $basket->id }})">
                                                Edit
                                            </x-admin.button>
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleActive({{ $basket->id }})">
                                                {{ $basket->is_active ? 'Disable' : 'Enable' }}
                                            </x-admin.button>
                                            <x-admin.button type="button" variant="danger" size="sm" wire:click="deleteBasket({{ $basket->id }})" wire:confirm="Delete this weekly basket?">
                                                Delete
                                            </x-admin.button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">
                {{ $baskets->links() }}
            </div>
        @endif
    </x-admin.card>

    <x-admin.modal
        name="weekly-basket-form-modal"
        :title="$editingBasketId ? 'Edit weekly basket' : 'New weekly basket'"
        maxWidth="2xl"
    >
        @can('weekly-baskets.manage')
            <form wire:submit="saveBasket" class="space-y-4">
                <x-admin.input label="Basket name" wire:model="name" />
                <div>
                    <label class="mb-1 block text-sm font-medium text-[var(--nb-text-primary)]">Short description</label>
                    <textarea
                        wire:model="description"
                        rows="3"
                        class="w-full rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                    ></textarea>
                    @error('description') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.input label="Starts at" type="datetime-local" wire:model="startsAt" />
                    <x-admin.input label="Ends at" type="datetime-local" wire:model="endsAt" />
                </div>
                @error('ends_at') <p class="text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.input label="Display order" type="number" min="0" wire:model="displayOrder" />
                    <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-3">
                        <div>
                            <div class="text-sm font-medium text-[var(--nb-text-primary)]">Active</div>
                            <p class="text-xs text-[var(--nb-text-secondary)]">Inactive baskets stay hidden on the storefront.</p>
                        </div>
                        <x-admin.toggle wire:model.live="isActive" />
                    </div>
                </div>

                <div class="rounded-xl border border-[var(--nb-border)] p-4 space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-sm font-semibold text-[var(--nb-text-primary)]">Basket products</h3>
                        <span class="text-xs text-[var(--nb-text-secondary)]">{{ count($selectedItems) }} item(s)</span>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-4">
                        <div class="sm:col-span-2">
                            <x-admin.select
                                label="Product"
                                wire:model.live="addProductId"
                                :options="$products->mapWithKeys(fn ($p) => [$p->id => $p->name])->all()"
                            />
                        </div>
                        <x-admin.select
                            label="Package"
                            wire:model="addPackageId"
                            :options="$packages->mapWithKeys(fn ($p) => [$p->id => $p->label().' — ₹'.number_format(((int) $p->selling_price_paise) / 100, 2)])->all()"
                        />
                        <x-admin.input label="Qty" type="number" min="1" wire:model="addQuantity" />
                    </div>
                    <x-admin.button type="button" variant="secondary" size="sm" wire:click="addSelectedItem">
                        Add product
                    </x-admin.button>
                    @error('items') <p class="text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                    @error('selectedItems') <p class="text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                    @error('addPackageId') <p class="text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror

                    <div class="space-y-2">
                        @forelse ($selectedItems as $index => $row)
                            <div class="flex flex-wrap items-center gap-3 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-3" wire:key="basket-item-{{ $row['product_id'] }}-{{ $row['product_package_id'] }}">
                                <div class="min-w-0 flex-1">
                                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $row['product_name'] }}</div>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">
                                        {{ $row['package_label'] }}
                                        • ₹{{ number_format(((int) $row['selling_paise']) / 100, 0) }}
                                        @if ((int) $row['mrp_paise'] > (int) $row['selling_paise'])
                                            <span class="line-through">₹{{ number_format(((int) $row['mrp_paise']) / 100, 0) }}</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="w-24">
                                    <input
                                        type="number"
                                        min="1"
                                        wire:model.live="selectedItems.{{ $index }}.quantity"
                                        class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-2 py-1.5 text-sm"
                                    >
                                </div>
                                <x-admin.button type="button" variant="danger" size="sm" wire:click="removeSelectedItem({{ $index }})">
                                    Remove
                                </x-admin.button>
                            </div>
                        @empty
                            <p class="text-sm text-[var(--nb-text-secondary)]">No products added yet.</p>
                        @endforelse
                    </div>
                </div>

                <div class="rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4 space-y-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="text-sm font-semibold text-[var(--nb-text-primary)]">Pricing</h3>
                            <p class="text-xs text-[var(--nb-text-secondary)]">
                                Calculated from components:
                                MRP ₹{{ number_format($calculatedMrpPaise / 100, 2) }}
                                · Sell ₹{{ number_format($calculatedSellingPaise / 100, 2) }}
                            </p>
                        </div>
                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="resetPricesToCalculated">
                            Reset to calculated
                        </x-admin.button>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-admin.input label="Final basket MRP (₹)" type="number" step="0.01" min="0" wire:model.live="mrpRupees" />
                        <x-admin.input label="Final selling price (₹)" type="number" step="0.01" min="0" wire:model.live="sellingRupees" />
                    </div>
                    @php
                        $finalMrp = (int) round(((float) $mrpRupees) * 100);
                        $finalSell = (int) round(((float) $sellingRupees) * 100);
                        $savings = max(0, $finalMrp - $finalSell);
                    @endphp
                    <p class="text-xs text-[var(--nb-text-secondary)]">
                        @if ($pricesManual)
                            Manual override active.
                        @else
                            Final prices track calculated component totals.
                        @endif
                        @if ($savings > 0)
                            Customer savings: ₹{{ number_format($savings / 100, 2) }}.
                        @endif
                    </p>
                </div>

                <div class="flex justify-end gap-2 border-t border-[var(--nb-border)] pt-4">
                    <x-admin.button type="button" variant="secondary" size="sm" x-on:click="$dispatch('close-modal', 'weekly-basket-form-modal')">Cancel</x-admin.button>
                    <x-admin.button type="submit" variant="primary" size="sm">Save basket</x-admin.button>
                </div>
            </form>
        @endcan
    </x-admin.modal>
</div>
