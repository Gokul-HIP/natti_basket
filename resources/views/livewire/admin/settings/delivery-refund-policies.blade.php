<div class="space-y-6">
    <x-admin.page-header
        title="Delivery Failure Refund Policies"
        subtitle="Configure delivery-charge refund percentages for each delivery failure reason when orders are returned to store."
    >
        <x-slot:actions>
            <x-admin.button href="{{ route('admin.orders.index') }}" variant="secondary" size="sm">Back to Orders</x-admin.button>
        </x-slot:actions>
    </x-admin.page-header>

    @if (session('status'))
        <x-admin.alert variant="success">{{ session('status') }}</x-admin.alert>
    @endif

    @php
        $nonRefundableKeys = ['customer_unavailable', 'customer_refused', 'address_issue'];
        $nonRefundable = $policies->filter(fn ($p) => in_array($p->failure_reason->value, $nonRefundableKeys, true));
        $refundable = $policies->reject(fn ($p) => in_array($p->failure_reason->value, $nonRefundableKeys, true));
    @endphp

    @foreach ([
        ['heading' => 'Non-Refundable Delivery Charge Defaults (0%)', 'desc' => 'Customer-side or address-side failure reasons where delivery charges are normally non-refundable.', 'items' => $nonRefundable],
        ['heading' => 'Refundable Delivery Charge Defaults (100%)', 'desc' => 'Store or delivery-partner failure reasons where delivery charges are normally refunded.', 'items' => $refundable],
    ] as $group)
        <x-admin.card :title="$group['heading']" :subtitle="$group['desc']">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                @foreach ($group['items'] as $policy)
                    <div class="flex flex-col justify-between rounded-xl border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4 space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="font-semibold text-[var(--nb-text-primary)]">{{ $policy->label }}</div>
                                <div class="text-xs text-[var(--nb-text-secondary)]">Saved: {{ $policy->refund_percentage }}%</div>
                            </div>
                            <x-admin.badge :variant="$policy->is_active ? 'success' : 'neutral'">
                                {{ $policy->is_active ? 'Active' : 'Inactive' }}
                            </x-admin.badge>
                        </div>

                        <div class="space-y-3 text-sm">
                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Refund Percentage (%)</label>
                                <input type="number" min="0" max="100" wire:model="percentages.{{ $policy->id }}" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-1.5 text-sm" />
                                @error('refund_percentage') <p class="mt-1 text-xs text-[var(--nb-danger)]">{{ $message }}</p> @enderror
                            </div>

                            <label class="flex items-center gap-2 text-xs font-medium text-[var(--nb-text-primary)]">
                                <input type="checkbox" wire:model="activeFlags.{{ $policy->id }}" />
                                Policy Active
                            </label>

                            <div>
                                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Notes</label>
                                <textarea rows="2" wire:model="notes.{{ $policy->id }}" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-1.5 text-xs"></textarea>
                            </div>
                        </div>

                        <div class="pt-1">
                            <x-admin.button wire:click="savePolicy({{ $policy->id }})" wire:loading.attr="disabled" variant="primary" size="sm" class="w-full">
                                Save Policy
                            </x-admin.button>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-admin.card>
    @endforeach
</div>
