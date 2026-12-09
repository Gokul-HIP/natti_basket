<div class="space-y-6">
    <x-admin.page-header
        title="Delivery Failure Refund Policies"
        subtitle="Configure default refund percentages for failed-delivery reasons when orders are returned to store."
    />

    @if (session('status'))
        <x-admin.alert variant="success">{{ session('status') }}</x-admin.alert>
    @endif

    <x-admin.card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                    <tr>
                        <th class="px-4 py-3">Failure Reason</th>
                        <th class="px-4 py-3">Refund %</th>
                        <th class="px-4 py-3">Active</th>
                        <th class="px-4 py-3">Notes</th>
                        <th class="px-4 py-3 text-right">Save</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[var(--nb-border)]">
                    @foreach ($policies as $policy)
                        <tr>
                            <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">{{ $policy->label }}</td>
                            <td class="px-4 py-3">
                                <input type="number" min="0" max="100" wire:model="percentages.{{ $policy->id }}" class="w-24 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-2 py-1 text-sm" />
                            </td>
                            <td class="px-4 py-3">
                                <input type="checkbox" wire:model="activeFlags.{{ $policy->id }}" />
                            </td>
                            <td class="px-4 py-3">
                                <input type="text" wire:model="notes.{{ $policy->id }}" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-2 py-1 text-sm" />
                            </td>
                            <td class="px-4 py-3 text-right">
                                <x-admin.button wire:click="savePolicy({{ $policy->id }})" variant="primary" size="sm">Save</x-admin.button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-admin.card>
</div>
