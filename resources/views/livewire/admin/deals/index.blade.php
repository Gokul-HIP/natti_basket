<div class="space-y-6">
    <x-admin.page-header
        title="Deal of the Day"
        subtitle="Time-windowed product deals with a single active winner per product."
    >
        <x-slot:actions>
            @can('deals.manage')
                <x-admin.button type="button" variant="primary" icon="add" wire:click="startCreate">
                    New campaign
                </x-admin.button>
            @endcan
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        @if ($campaigns->isEmpty())
            <x-admin.empty-state
                icon="local_offer"
                title="No deal campaigns yet"
                description="Create a campaign and add one or more products with deal prices."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)]">
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="px-4 py-3 font-medium">Title</th>
                            <th class="px-4 py-3 font-medium">Window</th>
                            <th class="px-4 py-3 font-medium">Products</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($campaigns as $campaign)
                            @php
                                $isLive = $campaign->is_active && $campaign->isWindowOpen($now);
                                $isScheduled = $campaign->is_active && $campaign->starts_at > $now;
                                $isEnded = $campaign->ends_at <= $now;
                                if (! $campaign->is_active) {
                                    $statusLabel = 'Inactive';
                                    $statusVariant = 'neutral';
                                } elseif ($isLive) {
                                    $statusLabel = 'Live';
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
                                $chipProducts = $campaign->products->take(3);
                            @endphp
                            <tr class="border-t border-[var(--nb-border)]" wire:key="deal-{{ $campaign->id }}">
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">{{ $campaign->title }}</td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)] whitespace-nowrap">
                                    {{ $campaign->starts_at?->timezone(config('app.timezone'))->format('j M, g:i A') }}
                                    →
                                    {{ $campaign->ends_at?->timezone(config('app.timezone'))->format('j M, g:i A') }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="text-xs font-semibold text-[var(--nb-text-primary)]">{{ $campaign->products_count }}</span>
                                        @foreach ($chipProducts as $row)
                                            <span class="inline-flex max-w-[9rem] truncate rounded-full border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] px-2 py-0.5 text-[11px] text-[var(--nb-text-secondary)]">
                                                {{ $row->product?->name ?? ('#'.$row->product_id) }}
                                            </span>
                                        @endforeach
                                        @if ($campaign->products_count > 3)
                                            <span class="text-[11px] text-[var(--nb-text-muted)]">+{{ $campaign->products_count - 3 }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$statusVariant" :dot="true">{{ $statusLabel }}</x-admin.badge>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="inspectProducts({{ $campaign->id }})">
                                            Products
                                        </x-admin.button>
                                        @can('deals.manage')
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="startEdit({{ $campaign->id }})">
                                                Edit
                                            </x-admin.button>
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleActive({{ $campaign->id }})">
                                                {{ $campaign->is_active ? 'Deactivate' : 'Activate' }}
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
                {{ $campaigns->links() }}
            </div>
        @endif
    </x-admin.card>

    <x-admin.modal
        name="deal-campaign-form-modal"
        :title="$editingCampaignId ? 'Edit campaign' : 'New campaign'"
        size="5xl"
    >
        @can('deals.manage')
            <form wire:submit="saveCampaign" class="space-y-6">
                <section class="space-y-3 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)]/40 p-4">
                    <h3 class="text-sm font-semibold text-[var(--nb-text-primary)]">Details</h3>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <div class="md:col-span-2">
                            <x-admin.input label="Title" wire:model="title" />
                        </div>
                        <x-admin.input label="Starts at" type="datetime-local" wire:model="startsAt" />
                        <x-admin.input label="Ends at" type="datetime-local" wire:model="endsAt" />
                    </div>
                    <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-3">
                        <div>
                            <div class="text-sm font-medium text-[var(--nb-text-primary)]">Active</div>
                            <p class="text-xs text-[var(--nb-text-secondary)]">Inactive campaigns never win the single-product guard.</p>
                        </div>
                        <x-admin.toggle wire:model.live="isActive" />
                    </div>
                </section>

                <section class="space-y-3 rounded-xl border border-[var(--nb-border)] p-4">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <h3 class="text-sm font-semibold text-[var(--nb-text-primary)]">Products</h3>
                        <p class="text-xs text-[var(--nb-text-secondary)]">Each product needs its own deal price below catalogue.</p>
                    </div>

                    <div class="relative">
                        <x-admin.input
                            label="Search products"
                            wire:model.live.debounce.300ms="productSearch"
                            placeholder="Name or SKU"
                            icon="search"
                        />
                        @if ($productResults->isNotEmpty())
                            <div class="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface)] shadow-card">
                                @foreach ($productResults as $product)
                                    <button
                                        type="button"
                                        wire:key="deal-search-{{ $product->id }}"
                                        wire:click="addProduct({{ $product->id }})"
                                        class="flex w-full items-center justify-between gap-3 border-b border-[var(--nb-border)] px-3 py-2 text-left text-sm last:border-b-0 hover:bg-[var(--nb-surface-muted)]"
                                    >
                                        <span class="min-w-0">
                                            <span class="block truncate font-medium text-[var(--nb-text-primary)]">{{ $product->name }}</span>
                                            <span class="block truncate text-xs text-[var(--nb-text-secondary)]">{{ $product->sku }}</span>
                                        </span>
                                        <span class="shrink-0 text-xs font-semibold text-[var(--nb-text-secondary)]">
                                            ₹{{ number_format($product->selling_price_paise / 100, 2) }}
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                        @error('selectedProducts')
                            <p class="mt-1 text-xs text-[var(--nb-danger-text)]">{{ $message }}</p>
                        @enderror
                        @error('productId')
                            <p class="mt-1 text-xs text-[var(--nb-danger-text)]">{{ $message }}</p>
                        @enderror
                    </div>

                    @if (count($selectedProducts) > 0)
                        <div class="flex flex-col gap-2 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)]/50 p-3 sm:flex-row sm:items-end">
                            <div class="flex-1">
                                <x-admin.input
                                    label="Apply % off to all selected"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    max="99.99"
                                    wire:model="bulkPercentOff"
                                    hint="Round half-up to paise; still must stay below catalogue."
                                />
                            </div>
                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="applyPercentOffToAll">
                                Apply to all
                            </x-admin.button>
                        </div>
                    @endif

                    <div class="space-y-2">
                        @forelse ($selectedProducts as $index => $row)
                            @php
                                $dealPaise = (int) round(((float) ($row['deal_price_rupees'] ?: 0)) * 100, mode: PHP_ROUND_HALF_UP);
                                $catalogue = (int) $row['catalogue_paise'];
                                $discountPct = $catalogue > 0 && $dealPaise > 0 && $dealPaise < $catalogue
                                    ? round((($catalogue - $dealPaise) / $catalogue) * 100, 1)
                                    : null;
                            @endphp
                            <div
                                wire:key="deal-selected-{{ $row['product_id'] }}"
                                class="rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-3 {{ $errors->has('selectedProducts.'.$index.'.deal_price_rupees') || $errors->has('selectedProducts.'.$index.'.product_id') ? 'border-[var(--nb-danger-border)]' : '' }}"
                            >
                                <div class="grid grid-cols-1 gap-3 lg:grid-cols-12 lg:items-end">
                                    <div class="lg:col-span-4">
                                        <div class="text-sm font-medium text-[var(--nb-text-primary)]">{{ $row['name'] }}</div>
                                        <div class="text-xs text-[var(--nb-text-secondary)]">{{ $row['sku'] }} · {{ $row['unit_label'] }}</div>
                                    </div>
                                    <div class="lg:col-span-2">
                                        <div class="text-xs text-[var(--nb-text-secondary)]">Catalogue</div>
                                        <div class="text-sm font-semibold text-[var(--nb-text-primary)]">₹{{ number_format($catalogue / 100, 2) }}</div>
                                    </div>
                                    <div class="lg:col-span-3">
                                        <x-admin.input
                                            label="Deal price (₹)"
                                            type="number"
                                            step="0.01"
                                            min="0.01"
                                            wire:model.live="selectedProducts.{{ $index }}.deal_price_rupees"
                                        />
                                        @error('selectedProducts.'.$index.'.deal_price_rupees')
                                            <p class="mt-1 text-xs text-[var(--nb-danger-text)]">{{ $message }}</p>
                                        @enderror
                                        @error('selectedProducts.'.$index.'.product_id')
                                            <p class="mt-1 text-xs text-[var(--nb-danger-text)]">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div class="lg:col-span-2">
                                        @if ($discountPct !== null)
                                            <x-admin.badge variant="success">{{ $discountPct }}% off</x-admin.badge>
                                        @else
                                            <x-admin.badge variant="neutral">—</x-admin.badge>
                                        @endif
                                    </div>
                                    <div class="lg:col-span-1 lg:text-right">
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="removeProduct({{ $row['product_id'] }})">
                                            Remove
                                        </x-admin.button>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <p class="rounded-xl border border-dashed border-[var(--nb-border)] px-4 py-6 text-center text-sm text-[var(--nb-text-secondary)]">
                                Search and click products to add them to this campaign.
                            </p>
                        @endforelse
                    </div>
                </section>

                <div class="flex flex-wrap justify-end gap-2 border-t border-[var(--nb-border)] pt-4">
                    <x-admin.button type="button" variant="secondary" size="sm" @click="$dispatch('close-modal', 'deal-campaign-form-modal')">
                        Cancel
                    </x-admin.button>
                    <x-admin.button type="submit" variant="primary" size="sm">
                        {{ $editingCampaignId ? 'Update campaign' : 'Save campaign' }}
                    </x-admin.button>
                </div>
            </form>
        @else
            <p class="text-sm text-[var(--nb-text-secondary)]">View only.</p>
        @endcan
    </x-admin.modal>

    <x-admin.modal name="deal-campaign-products-modal" title="Campaign products" maxWidth="2xl">
        <div class="mb-3 flex justify-end">
            <x-admin.button type="button" variant="secondary" size="sm" wire:click="clearInspect">Close</x-admin.button>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                <thead class="bg-[var(--nb-surface-muted)]">
                    <tr class="text-left text-[var(--nb-text-secondary)]">
                        <th class="px-3 py-2 font-medium">Product</th>
                        <th class="px-3 py-2 font-medium">Deal price</th>
                        <th class="px-3 py-2 font-medium">Row status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[var(--nb-border)]">
                    @forelse ($inspectedProducts as $row)
                        <tr>
                            <td class="px-3 py-2">{{ $row->product?->name ?? ('#'.$row->product_id) }}</td>
                            <td class="px-3 py-2">₹{{ number_format($row->deal_price_paise / 100, 2) }}</td>
                            <td class="px-3 py-2">
                                <x-admin.badge :variant="$row->is_active ? 'success' : 'neutral'">
                                    {{ $row->is_active ? 'Active' : 'Inactive' }}
                                </x-admin.badge>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="px-3 py-6 text-center text-[var(--nb-text-secondary)]">No products on this campaign.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-admin.modal>
</div>
