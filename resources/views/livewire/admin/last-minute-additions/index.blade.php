<div class="space-y-6">
    <x-admin.page-header title="Last-Minute Additions" subtitle="One active configuration per product with exclusive windows." />

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-admin.card :title="$editingAdditionId ? 'Edit LMA #'.$editingAdditionId : 'Add LMA product'" class="xl:col-span-1">
            <form wire:submit="saveAddition" class="space-y-3">
                <x-admin.select
                    label="Product"
                    wire:model="productId"
                    :options="$products->mapWithKeys(fn ($p) => [$p->id => $p->name])->all()"
                    :disabled="$editingAdditionId !== null"
                />
                <x-admin.input label="Starts at" type="datetime-local" wire:model="startsAt" />
                <x-admin.input label="Ends at" type="datetime-local" wire:model="endsAt" />
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="isActive" /> Active</label>
                <div class="flex flex-wrap gap-2">
                    <x-admin.button type="submit" variant="primary" size="sm">{{ $editingAdditionId ? 'Update' : 'Save' }}</x-admin.button>
                    @if ($editingAdditionId)
                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="startCreate">Cancel edit</x-admin.button>
                    @endif
                </div>
            </form>
        </x-admin.card>

        <x-admin.card title="Configured products" class="xl:col-span-2">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="py-2 pr-3">Order</th>
                            <th class="py-2 pr-3">Product</th>
                            <th class="py-2 pr-3">Window</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($additions as $addition)
                            <tr class="border-t border-[var(--nb-border)]" wire:key="lma-{{ $addition->id }}">
                                <td class="py-2 pr-3">
                                    <div class="flex gap-1">
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="moveOrder({{ $addition->id }}, 'up')">↑</x-admin.button>
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="moveOrder({{ $addition->id }}, 'down')">↓</x-admin.button>
                                    </div>
                                </td>
                                <td class="py-2 pr-3">{{ $addition->product?->name ?? ('#'.$addition->product_id) }}</td>
                                <td class="py-2 pr-3">{{ $addition->starts_at }} → {{ $addition->ends_at }}</td>
                                <td class="py-2 pr-3">
                                    <x-admin.badge :variant="$addition->isWindowOpen() ? 'success' : 'neutral'">
                                        {{ $addition->isWindowOpen() ? 'Live' : ($addition->is_active ? 'Scheduled/Ended' : 'Inactive') }}
                                    </x-admin.badge>
                                </td>
                                <td class="py-2">
                                    <div class="flex flex-wrap gap-2">
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="startEdit({{ $addition->id }})">Edit</x-admin.button>
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleActive({{ $addition->id }})">
                                            {{ $addition->is_active ? 'Deactivate' : 'Activate' }}
                                        </x-admin.button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-6 text-center text-[var(--nb-text-secondary)]">No Last-Minute Additions yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $additions->links() }}</div>
        </x-admin.card>
    </div>
</div>
