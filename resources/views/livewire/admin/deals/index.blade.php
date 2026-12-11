<div class="space-y-6">
    <x-admin.page-header title="Deal of the Day" subtitle="Time-windowed product deals with single-winner guards." />

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-admin.card :title="$editingCampaignId ? 'Edit campaign #'.$editingCampaignId : 'Create campaign'" class="xl:col-span-1">
            @can('deals.manage')
                <form wire:submit="saveCampaign" class="space-y-3">
                    <x-admin.input label="Title" wire:model="title" />
                    <x-admin.input label="Starts at" type="datetime-local" wire:model="startsAt" />
                    <x-admin.input label="Ends at" type="datetime-local" wire:model="endsAt" />
                    <x-admin.select
                        label="Product"
                        wire:model.live="productId"
                        placeholder="Select a product"
                        :options="$products->mapWithKeys(fn ($p) => [$p->id => $p->name.' (₹'.number_format($p->selling_price_paise / 100, 2).')'])->all()"
                    />
                    <x-admin.input label="Deal price (₹)" type="number" step="0.01" wire:model="dealPriceRupees" hint="Must be below the product catalogue selling price." />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="isActive" /> Active</label>
                    <div class="flex flex-wrap gap-2">
                        <x-admin.button type="submit" variant="primary" size="sm">{{ $editingCampaignId ? 'Update deal' : 'Save deal' }}</x-admin.button>
                        @if ($editingCampaignId)
                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="startCreate">Cancel edit</x-admin.button>
                        @endif
                    </div>
                </form>
            @else
                <p class="text-sm text-[var(--nb-text-secondary)]">View only.</p>
            @endcan
        </x-admin.card>

        <x-admin.card title="Campaigns" class="xl:col-span-2">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="py-2 pr-3">Title</th>
                            <th class="py-2 pr-3">Window</th>
                            <th class="py-2 pr-3">Products</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($campaigns as $campaign)
                            <tr class="border-t border-[var(--nb-border)]" wire:key="deal-{{ $campaign->id }}">
                                <td class="py-2 pr-3">{{ $campaign->title }}</td>
                                <td class="py-2 pr-3">{{ $campaign->starts_at }} → {{ $campaign->ends_at }}</td>
                                <td class="py-2 pr-3">{{ $campaign->products_count }}</td>
                                <td class="py-2 pr-3">
                                    <x-admin.badge :variant="$campaign->is_active ? 'success' : 'neutral'">
                                        {{ $campaign->is_active ? 'Active' : 'Inactive' }}
                                    </x-admin.badge>
                                </td>
                                <td class="py-2">
                                    <div class="flex flex-wrap gap-2">
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="inspectProducts({{ $campaign->id }})">Products</x-admin.button>
                                        @can('deals.manage')
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="startEdit({{ $campaign->id }})">Edit</x-admin.button>
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleActive({{ $campaign->id }})">
                                                {{ $campaign->is_active ? 'Deactivate' : 'Activate' }}
                                            </x-admin.button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-6 text-center text-[var(--nb-text-secondary)]">No deal campaigns yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $campaigns->links() }}</div>
        </x-admin.card>
    </div>

    @if ($inspectingCampaignId)
        <x-admin.card title="Campaign products" subtitle="Campaign #{{ $inspectingCampaignId }}">
            <div class="mb-3">
                <x-admin.button type="button" variant="secondary" size="sm" wire:click="clearInspect">Close</x-admin.button>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="py-2 pr-3">Product</th>
                            <th class="py-2 pr-3">Deal price</th>
                            <th class="py-2">Row status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($inspectedProducts as $row)
                            <tr class="border-t border-[var(--nb-border)]">
                                <td class="py-2 pr-3">{{ $row->product?->name ?? ('#'.$row->product_id) }}</td>
                                <td class="py-2 pr-3">₹{{ number_format($row->deal_price_paise / 100, 2) }}</td>
                                <td class="py-2">
                                    <x-admin.badge :variant="$row->is_active ? 'success' : 'neutral'">
                                        {{ $row->is_active ? 'Active' : 'Inactive' }}
                                    </x-admin.badge>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-6 text-center text-[var(--nb-text-secondary)]">No products on this campaign.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.card>
    @endif
</div>
