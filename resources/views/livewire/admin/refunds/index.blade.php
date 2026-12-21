<div class="space-y-6">
    <x-admin.page-header
        title="Refunds"
        subtitle="Review, approve, process, reject, and reconcile customer refund requests."
    />

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-admin.card>
            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Pending Approval</div>
            <div class="mt-1 text-xl font-bold text-[var(--nb-text-primary)]">{{ $summary['pending_count'] }}</div>
        </x-admin.card>
        <x-admin.card>
            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Total Processed</div>
            <div class="mt-1 text-xl font-bold text-[var(--nb-text-primary)]">₹{{ number_format($summary['processed_paise'] / 100, 2) }}</div>
        </x-admin.card>
        <x-admin.card>
            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Failed / Reconciliation</div>
            <div class="mt-1 text-xl font-bold text-[var(--nb-text-primary)]">{{ $summary['attention_count'] }}</div>
        </x-admin.card>
    </div>

    <x-admin.card>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-[2fr_1fr]">
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search Refund or Order</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="NB-REF-..., NB-ORD-..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Status</label>
                <select wire:model.live="status" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Refunds</option>
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($refunds->isEmpty())
            <x-admin.empty-state icon="currency_exchange" title="No refunds found" description="No refund records match the selected filters." />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="whitespace-nowrap px-4 py-3">Refund Ref</th>
                            <th class="whitespace-nowrap px-4 py-3">Order & Customer</th>
                            <th class="whitespace-nowrap px-4 py-3">Payment Ref</th>
                            <th class="whitespace-nowrap px-4 py-3">Amount</th>
                            <th class="whitespace-nowrap px-4 py-3">Reason</th>
                            <th class="whitespace-nowrap px-4 py-3">Status</th>
                            <th class="whitespace-nowrap px-4 py-3">Dates</th>
                            <th class="whitespace-nowrap px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($refunds as $refund)
                            <tr class="hover:bg-[var(--nb-surface-muted)]">
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">{{ $refund->refund_reference }}</td>
                                <td class="px-4 py-3">
                                    @if ($refund->order)
                                        <a href="{{ route('admin.orders.show', $refund->order) }}" class="font-medium text-[var(--nb-primary)] hover:underline">
                                            {{ $refund->order->order_code }}
                                        </a>
                                        <div class="text-xs text-[var(--nb-text-secondary)]">{{ $refund->order->customerProfile?->user?->name ?? 'Customer' }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--nb-text-secondary)]">{{ $refund->payment?->payment_reference ?? 'N/A' }}</td>
                                <td class="px-4 py-3 font-semibold text-[var(--nb-text-primary)]">₹{{ number_format($refund->amount_paise / 100, 2) }}</td>
                                <td class="max-w-[220px] px-4 py-3 align-top text-xs text-[var(--nb-text-secondary)]">
                                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $refund->trigger_type }}</div>
                                    <div class="break-words">{{ $refund->reason }}</div>
                                </td>
                                <td class="px-4 py-3"><x-admin.badge :variant="$refund->status->badgeColor()">{{ $refund->status->label() }}</x-admin.badge></td>
                                <td class="whitespace-nowrap px-4 py-3 align-top text-xs text-[var(--nb-text-secondary)]">
                                    <div>Req: {{ $refund->created_at?->format('d M H:i') }}</div>
                                    @if ($refund->processed_at)
                                        <div>Proc: {{ $refund->processed_at->format('d M H:i') }}</div>
                                    @endif
                                </td>
                                <td class="min-w-[260px] px-4 py-3 align-top text-right">
                                    <div class="flex flex-wrap justify-end gap-1.5">
                                        <x-admin.button wire:click="inspectRefund({{ $refund->id }})" variant="secondary" size="sm">View Details</x-admin.button>
                                        @if ($refund->order)
                                            <x-admin.button href="{{ route('admin.orders.show', $refund->order) }}" variant="secondary" size="sm">View Order</x-admin.button>
                                        @endif
                                        @can('refunds.approve')
                                            @if (in_array($refund->status->value, ['pending', 'approved'], true))
                                                <x-admin.button wire:click="approveAndProcess({{ $refund->id }})" wire:loading.attr="disabled" variant="primary" size="sm">Approve & Process</x-admin.button>
                                            @elseif ($refund->canBeRetried())
                                                <x-admin.button wire:click="retryRefund({{ $refund->id }})" wire:loading.attr="disabled" variant="primary" size="sm">Retry Refund</x-admin.button>
                                            @elseif ($refund->canBeReconciled())
                                                <x-admin.button wire:click="reconcile({{ $refund->id }})" wire:loading.attr="disabled" variant="secondary" size="sm">Reconcile Gateway</x-admin.button>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($refunds->hasPages())
            <div class="border-t border-[var(--nb-border)] px-[18px] py-[14px]">{{ $refunds->links() }}</div>
        @endif
        @endif
    </x-admin.card>

    @if ($inspectedRefund !== null)
        <x-admin.card title="Refund Details: {{ $inspectedRefund->refund_reference }}" subtitle="Refund history and Accounts Staff controls">
            <div class="mb-4 grid grid-cols-1 gap-3 text-xs sm:grid-cols-3" data-testid="refund-details">
                <div><span class="text-[var(--nb-text-secondary)]">Status:</span> <x-admin.badge :variant="$inspectedRefund->status->badgeColor()">{{ $inspectedRefund->status->label() }}</x-admin.badge></div>
                <div><span class="text-[var(--nb-text-secondary)]">Amount:</span> <span class="font-medium">₹{{ number_format($inspectedRefund->amount_paise / 100, 2) }}</span></div>
                <div><span class="text-[var(--nb-text-secondary)]">Destination:</span> <span class="font-medium">{{ $inspectedRefund->destination->label() }}</span></div>
                <div><span class="text-[var(--nb-text-secondary)]">Gateway:</span> <span class="font-medium">{{ $inspectedRefund->gatewayLabel() }}</span></div>
                <div><span class="text-[var(--nb-text-secondary)]">Gateway Refund ID:</span> <span class="break-all font-medium">{{ $inspectedRefund->gateway_refund_id ?? 'N/A' }}</span></div>
                <div><span class="text-[var(--nb-text-secondary)]">Gateway Status:</span> <span class="font-medium">{{ $inspectedRefund->gateway_status ?? 'N/A' }}</span></div>
                <div><span class="text-[var(--nb-text-secondary)]">Attempts:</span> <span class="font-medium">{{ $inspectedRefund->retry_count }}</span></div>
                <div><span class="text-[var(--nb-text-secondary)]">Requested By:</span> <span class="font-medium">{{ $inspectedRefund->requestedByUser?->name ?? 'System' }}</span></div>
                <div><span class="text-[var(--nb-text-secondary)]">Approved By:</span> <span class="font-medium">{{ $inspectedRefund->approvedByUser?->name ?? 'Pending' }}</span></div>
                <div class="sm:col-span-3"><span class="text-[var(--nb-text-secondary)]">Reason:</span> <span class="font-medium">{{ $inspectedRefund->reason }}</span></div>
                @if ($inspectedRefund->failure_reason)
                    <div class="sm:col-span-3 text-[var(--nb-danger-text)]"><span class="text-[var(--nb-text-secondary)]">Failure:</span> <span class="font-medium">{{ $inspectedRefund->failure_reason }}@if ($inspectedRefund->failure_code) ({{ $inspectedRefund->failure_code }})@endif</span></div>
                @endif
            </div>

            @can('refunds.approve')
                @if (in_array($inspectedRefund->status->value, ['pending', 'approved', 'failed'], true))
                    <div class="mb-4 flex flex-wrap items-center gap-2 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3">
                        <input type="text" wire:model="rejectReason" placeholder="Rejection reason (optional)..." class="min-w-[180px] flex-1 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-1.5 text-xs text-[var(--nb-text-primary)]" />
                        <x-admin.button wire:click="rejectRefund({{ $inspectedRefund->id }})" variant="danger" size="sm">Reject Refund</x-admin.button>
                    </div>
                @endif
            @endcan

            <div class="space-y-2 text-xs">
                @foreach ($inspectedRefund->events as $event)
                    <div class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-2.5">
                        <div class="font-medium text-[var(--nb-text-primary)]">
                            {{ $event->event_type }} ({{ $event->from_status ?? 'none' }} → {{ $event->to_status }})
                            @if ($event->attempt_no) <span class="text-[var(--nb-text-secondary)]">• attempt #{{ $event->attempt_no }}</span> @endif
                            @if ($event->source) <span class="text-[var(--nb-text-secondary)]">• {{ $event->source }}</span> @endif
                        </div>
                        <div class="text-[var(--nb-text-secondary)]">
                            {{ $event->notes }}@if ($event->gateway_refund_id) • {{ $event->gateway_refund_id }}@endif
                            • {{ $event->actor?->name ?? 'System' }} • {{ $event->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-4">
                <x-admin.button wire:click="closeInspection" variant="secondary" size="sm">Close Details</x-admin.button>
            </div>
        </x-admin.card>
    @endif
</div>
