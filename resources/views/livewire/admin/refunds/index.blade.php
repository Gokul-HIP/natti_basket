<div class="space-y-6">
    <x-admin.page-header
        title="Refunds"
        subtitle="Review, approve, process, and reconcile customer refund requests."
    />

    @if (session('status'))
        <x-admin.alert variant="success">{{ session('status') }}</x-admin.alert>
    @endif

    <x-admin.card>
        <div class="max-w-xs">
            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Status</label>
            <select wire:model.live="status" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                <option value="">All Refunds</option>
                @foreach ($statusOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($refunds->isEmpty())
            <x-admin.empty-state icon="currency_exchange" title="No refunds found" description="No refund records match the selected status." />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Reference</th>
                            <th class="px-4 py-3">Order</th>
                            <th class="px-4 py-3">Trigger / Reason</th>
                            <th class="px-4 py-3">Amount</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($refunds as $refund)
                            <tr>
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">{{ $refund->refund_reference }}</td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('admin.orders.show', $refund->order) }}" class="text-[var(--nb-primary)] hover:underline">
                                        {{ $refund->order?->order_code }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--nb-text-secondary)]">
                                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $refund->trigger_type }}</div>
                                    <div>{{ $refund->reason }}</div>
                                </td>
                                <td class="px-4 py-3 font-semibold">₹{{ number_format($refund->amount_paise / 100, 2) }}</td>
                                <td class="px-4 py-3"><x-admin.badge :variant="$refund->status->badgeColor()">{{ $refund->status->label() }}</x-admin.badge></td>
                                <td class="px-4 py-3 text-right">
                                    @can('refunds.approve')
                                        @if (in_array($refund->status->value, ['pending', 'approved', 'failed'], true))
                                            <x-admin.button wire:click="approveAndProcess({{ $refund->id }})" variant="primary" size="sm">
                                                Approve & Process
                                            </x-admin.button>
                                        @elseif ($refund->status->value === 'reconciliation_required')
                                            <x-admin.button wire:click="reconcile({{ $refund->id }})" variant="secondary" size="sm">
                                                Reconcile Gateway
                                            </x-admin.button>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">{{ $refunds->links() }}</div>
        @endif
    </x-admin.card>
</div>
