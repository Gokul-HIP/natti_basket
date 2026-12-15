<div class="space-y-6">
    <x-admin.page-header
        title="Free Gifts"
        subtitle="Configure spend thresholds and free gift products for authenticated carts."
    >
        <x-slot:actions>
            @can('free-gifts.manage')
                <x-admin.button type="button" variant="primary" icon="add" wire:click="startCreate">
                    New gift rule
                </x-admin.button>
            @endcan
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        @if ($rules->isEmpty())
            <x-admin.empty-state
                icon="card_giftcard"
                title="No free gift rules yet"
                description="Create spend milestones so customers can unlock free products from their basket."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)]">
                        <tr class="text-left text-[var(--nb-text-secondary)]">
                            <th class="px-4 py-3 font-medium">Order</th>
                            <th class="px-4 py-3 font-medium">Rule</th>
                            <th class="px-4 py-3 font-medium">Threshold</th>
                            <th class="px-4 py-3 font-medium">Gift product</th>
                            <th class="px-4 py-3 font-medium">Package</th>
                            <th class="px-4 py-3 font-medium">Claims</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($rules as $rule)
                            <tr wire:key="gift-rule-{{ $rule->id }}">
                                <td class="px-4 py-3 font-data-mono">{{ $rule->display_order }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $rule->name }}</div>
                                    @if ($rule->display_name)
                                        <div class="text-xs text-[var(--nb-text-secondary)]">{{ $rule->display_name }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-data-mono">₹{{ number_format(((int) $rule->threshold_paise) / 100, 2) }}</td>
                                <td class="px-4 py-3">{{ $rule->product?->name ?? '#'.$rule->product_id }}</td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)]">{{ $rule->package?->label() ?? '—' }}</td>
                                <td class="px-4 py-3 font-data-mono">{{ $rule->claims_count }}</td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$rule->is_active ? 'ready' : 'neutral'" :dot="true">
                                        {{ $rule->is_active ? 'Active' : 'Inactive' }}
                                    </x-admin.badge>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        @can('free-gifts.manage')
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="startEdit({{ $rule->id }})">
                                                Edit
                                            </x-admin.button>
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="toggleActive({{ $rule->id }})">
                                                {{ $rule->is_active ? 'Disable' : 'Enable' }}
                                            </x-admin.button>
                                            <x-admin.button type="button" variant="danger" size="sm" wire:click="deleteRule({{ $rule->id }})" wire:confirm="Delete this gift rule?">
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
                {{ $rules->links() }}
            </div>
        @endif
    </x-admin.card>

    <x-admin.modal
        name="free-gift-form-modal"
        :title="$editingRuleId ? 'Edit free gift' : 'New free gift'"
        maxWidth="lg"
    >
        @can('free-gifts.manage')
            <form wire:submit="saveRule" class="space-y-4">
                <x-admin.input label="Internal rule name" wire:model="name" />
                <x-admin.input label="Customer-facing name" wire:model="displayName" />
                <x-admin.input label="Minimum cart threshold (₹)" type="number" step="0.01" min="0.01" wire:model="thresholdRupees" />
                <x-admin.select
                    label="Gift product"
                    wire:model.live="productId"
                    :options="$products->mapWithKeys(fn ($p) => [$p->id => $p->name])->all()"
                />
                <x-admin.select
                    label="Gift package"
                    wire:model="packageId"
                    :options="$packages->mapWithKeys(fn ($p) => [$p->id => $p->label().' — ₹'.number_format(((int) $p->selling_price_paise) / 100, 2)])->all()"
                />
                <x-admin.input label="Display order" type="number" min="0" wire:model="displayOrder" />
                <div class="flex items-center justify-between gap-4 rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface)] p-3">
                    <div>
                        <div class="text-sm font-medium text-[var(--nb-text-primary)]">Active</div>
                        <p class="text-xs text-[var(--nb-text-secondary)]">Inactive rules do not unlock new claims.</p>
                    </div>
                    <x-admin.toggle wire:model.live="isActive" />
                </div>
                <div class="flex justify-end gap-2 border-t border-[var(--nb-border)] pt-4">
                    <x-admin.button type="button" variant="secondary" size="sm" x-on:click="$dispatch('close-modal', 'free-gift-form-modal')">Cancel</x-admin.button>
                    <x-admin.button type="submit" variant="primary" size="sm">Save gift rule</x-admin.button>
                </div>
            </form>
        @endcan
    </x-admin.modal>
</div>
