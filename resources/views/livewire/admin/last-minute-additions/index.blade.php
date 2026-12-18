<div class="space-y-6">
    <x-admin.page-header
        title="Last-Minute Additions"
        subtitle="One active configuration per product with exclusive windows."
    >
        <x-slot:actions>
            @can('last-minute-additions.manage')
                <x-admin.button type="button" variant="primary" icon="add" wire:click="startCreate">
                    New addition
                </x-admin.button>
            @endcan
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        @if ($additions->isEmpty())
            <x-admin.empty-state
                icon="bolt"
                title="No Last-Minute Additions yet"
                description="Add a product with a live window to surface it at checkout."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)]">
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="px-4 py-3 font-medium">Order</th>
                            <th class="px-4 py-3 font-medium">Product</th>
                            <th class="px-4 py-3 font-medium">Window</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($additions as $addition)
                            @php
                                $now = now();
                                $isActiveWindow = $addition->is_active && $addition->isWindowOpen($now);
                                $isScheduled = $addition->is_active && $addition->starts_at && $addition->starts_at > $now;
                                $isEnded = $addition->ends_at && $addition->ends_at < $now;
                                if (! $addition->is_active) {
                                    $statusLabel = 'Inactive';
                                    $statusVariant = 'neutral';
                                } elseif ($isActiveWindow) {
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
                            <tr class="border-t border-[var(--nb-border)]" wire:key="lma-{{ $addition->id }}">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <x-admin.button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            icon="keyboard_arrow_up"
                                            wire:click="moveOrder({{ $addition->id }}, 'up')"
                                            title="Move up"
                                        />
                                        <x-admin.button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            icon="keyboard_arrow_down"
                                            wire:click="moveOrder({{ $addition->id }}, 'down')"
                                            title="Move down"
                                        />
                                    </div>
                                </td>
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">
                                    {{ $addition->product?->name ?? ('#'.$addition->product_id) }}
                                </td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)] whitespace-nowrap">
                                    {{ $addition->starts_at?->timezone(config('app.timezone'))->format('j M, g:i A') }}
                                    →
                                    {{ $addition->ends_at?->timezone(config('app.timezone'))->format('j M, g:i A') }}
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$statusVariant" :dot="true">{{ $statusLabel }}</x-admin.badge>
                                    @if (isset($storefrontBlocks[$addition->id]))
                                        <p class="mt-1 text-xs text-[var(--nb-text-secondary)]" data-testid="lma-storefront-block-{{ $addition->id }}">
                                            Hidden on storefront: {{ $storefrontBlocks[$addition->id] }}
                                        </p>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        @can('last-minute-additions.manage')
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="startEdit({{ $addition->id }})">
                                                Edit
                                            </x-admin.button>
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleActive({{ $addition->id }})">
                                                {{ $addition->is_active ? 'Deactivate' : 'Activate' }}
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
                {{ $additions->links() }}
            </div>
        @endif
    </x-admin.card>

    <x-admin.modal
        name="lma-form-modal"
        :title="$editingAdditionId ? 'Edit addition' : 'New addition'"
        maxWidth="lg"
    >
        @can('last-minute-additions.manage')
            <form wire:submit="saveAddition" class="space-y-4">
                <x-admin.select
                    label="Product"
                    wire:model="productId"
                    :options="$products->mapWithKeys(fn ($p) => [$p->id => $p->name])->all()"
                    :disabled="$editingAdditionId !== null"
                />
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <x-admin.input label="Starts at (Asia/Kolkata)" type="datetime-local" wire:model="startsAt" />
                    <x-admin.input label="Ends at (Asia/Kolkata)" type="datetime-local" wire:model="endsAt" />
                </div>
                <p class="text-xs text-[var(--nb-text-secondary)]">Times use the application timezone (Asia/Kolkata). Boundaries are inclusive.</p>
                <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-3">
                    <div>
                        <div class="text-sm font-medium text-[var(--nb-text-primary)]">Active</div>
                        <p class="text-xs text-[var(--nb-text-secondary)]">Inactive rows are hidden from checkout merchandising.</p>
                    </div>
                    <x-admin.toggle wire:model.live="isActive" />
                </div>
                <div class="flex justify-end gap-2 border-t border-[var(--nb-border)] pt-4">
                    <x-admin.button type="button" variant="secondary" size="sm" x-on:click="$dispatch('close-modal', 'lma-form-modal')">
                        Cancel
                    </x-admin.button>
                    <x-admin.button type="submit" variant="primary" size="sm">
                        {{ $editingAdditionId ? 'Update addition' : 'Save addition' }}
                    </x-admin.button>
                </div>
            </form>
        @endcan
    </x-admin.modal>
</div>
