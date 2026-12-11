<div class="space-y-6">
    <x-admin.page-header title="Delivery Instructions" subtitle="Predefined options snapshotted onto orders (custom text max 500 chars)." />

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-admin.card :title="$editingOptionId ? 'Edit option #'.$editingOptionId : 'Create option'" class="xl:col-span-1">
            <form wire:submit="saveOption" class="space-y-3">
                <x-admin.input label="Label" wire:model="label" />
                <x-admin.input label="Code" wire:model="code" />
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="isActive" /> Active</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="allowsCustomText" /> Allows custom text hint</label>
                <div class="flex flex-wrap gap-2">
                    <x-admin.button type="submit" variant="primary" size="sm">{{ $editingOptionId ? 'Update option' : 'Save option' }}</x-admin.button>
                    @if ($editingOptionId)
                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="startCreate">Cancel edit</x-admin.button>
                    @endif
                </div>
            </form>
        </x-admin.card>

        <x-admin.card title="Options" class="xl:col-span-2">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="py-2 pr-3">Order</th>
                            <th class="py-2 pr-3">Label</th>
                            <th class="py-2 pr-3">Code</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($options as $option)
                            <tr class="border-t border-[var(--nb-border)]" wire:key="di-{{ $option->id }}">
                                <td class="py-2 pr-3">
                                    <div class="flex gap-1">
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="moveOrder({{ $option->id }}, 'up')">↑</x-admin.button>
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="moveOrder({{ $option->id }}, 'down')">↓</x-admin.button>
                                    </div>
                                </td>
                                <td class="py-2 pr-3">{{ $option->label }}</td>
                                <td class="py-2 pr-3">{{ $option->code }}</td>
                                <td class="py-2 pr-3">
                                    <x-admin.badge :variant="$option->is_active ? 'success' : 'neutral'">
                                        {{ $option->is_active ? 'Active' : 'Inactive' }}
                                    </x-admin.badge>
                                </td>
                                <td class="py-2">
                                    <div class="flex flex-wrap gap-2">
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="startEdit({{ $option->id }})">Edit</x-admin.button>
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleActive({{ $option->id }})">
                                            {{ $option->is_active ? 'Deactivate' : 'Activate' }}
                                        </x-admin.button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-6 text-center text-[var(--nb-text-secondary)]">No options yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $options->links() }}</div>
        </x-admin.card>
    </div>
</div>
