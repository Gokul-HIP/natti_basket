<div class="space-y-6">
    <x-admin.page-header
        title="Delivery Instructions"
        subtitle="Predefined options snapshotted onto orders (custom text max 500 chars)."
    >
        <x-slot:actions>
            @can('delivery-instructions.manage')
                <x-admin.button type="button" variant="primary" icon="add" wire:click="startCreate">
                    New option
                </x-admin.button>
            @endcan
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        @if ($options->isEmpty())
            <x-admin.empty-state
                icon="forum"
                title="No delivery instruction options yet"
                description="Create predefined options customers and staff can attach to an order."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)]">
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="px-4 py-3 font-medium">Order</th>
                            <th class="px-4 py-3 font-medium">Label</th>
                            <th class="px-4 py-3 font-medium">Code</th>
                            <th class="px-4 py-3 font-medium">Custom text</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($options as $option)
                            <tr class="border-t border-[var(--nb-border)]" wire:key="di-{{ $option->id }}">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <x-admin.button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            icon="keyboard_arrow_up"
                                            wire:click="moveOrder({{ $option->id }}, 'up')"
                                            title="Move up"
                                        />
                                        <x-admin.button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            icon="keyboard_arrow_down"
                                            wire:click="moveOrder({{ $option->id }}, 'down')"
                                            title="Move down"
                                        />
                                    </div>
                                </td>
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">{{ $option->label }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-[var(--nb-text-secondary)]">{{ $option->code }}</td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)]">
                                    {{ $option->allows_custom_text ? 'Allowed' : 'No' }}
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$option->is_active ? 'success' : 'neutral'" :dot="true">
                                        {{ $option->is_active ? 'Active' : 'Inactive' }}
                                    </x-admin.badge>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        @can('delivery-instructions.manage')
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="startEdit({{ $option->id }})">
                                                Edit
                                            </x-admin.button>
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleActive({{ $option->id }})">
                                                {{ $option->is_active ? 'Deactivate' : 'Activate' }}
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
                {{ $options->links() }}
            </div>
        @endif
    </x-admin.card>

    <x-admin.modal
        name="delivery-instruction-form-modal"
        :title="$editingOptionId ? 'Edit option' : 'New option'"
        maxWidth="lg"
    >
        @can('delivery-instructions.manage')
            <form wire:submit="saveOption" class="space-y-4">
                <x-admin.input label="Label" wire:model="label" />
                <x-admin.input label="Code" wire:model="code" hint="Stable identifier snapshotted onto orders." />
                <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-3">
                    <div>
                        <div class="text-sm font-medium text-[var(--nb-text-primary)]">Active</div>
                        <p class="text-xs text-[var(--nb-text-secondary)]">Inactive options stay off new order pickers.</p>
                    </div>
                    <x-admin.toggle wire:model.live="isActive" />
                </div>
                <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-3">
                    <div>
                        <div class="text-sm font-medium text-[var(--nb-text-primary)]">Allows custom text</div>
                        <p class="text-xs text-[var(--nb-text-secondary)]">Optional free-text note, max 500 characters.</p>
                    </div>
                    <x-admin.toggle wire:model.live="allowsCustomText" />
                </div>
                <div class="flex justify-end gap-2 border-t border-[var(--nb-border)] pt-4">
                    <x-admin.button type="button" variant="secondary" size="sm" x-on:click="$dispatch('close-modal', 'delivery-instruction-form-modal')">
                        Cancel
                    </x-admin.button>
                    <x-admin.button type="submit" variant="primary" size="sm">
                        {{ $editingOptionId ? 'Update option' : 'Save option' }}
                    </x-admin.button>
                </div>
            </form>
        @endcan
    </x-admin.modal>
</div>
