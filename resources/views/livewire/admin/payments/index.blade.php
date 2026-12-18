<div class="space-y-6">
    <x-admin.page-header
        title="Payments"
        subtitle="Prepaid payment ledger, gateway references, transaction events, and mismatch status."
    />

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-admin.card>
            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Total Captured</div>
            <div class="mt-1 text-xl font-bold text-[var(--nb-text-primary)]">₹{{ number_format($summary['captured_paise'] / 100, 2) }}</div>
        </x-admin.card>
        <x-admin.card>
            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Paid Payments</div>
            <div class="mt-1 text-xl font-bold text-[var(--nb-text-primary)]">{{ $summary['paid_count'] }}</div>
        </x-admin.card>
        <x-admin.card>
            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Pending / Failed</div>
            <div class="mt-1 text-xl font-bold text-[var(--nb-text-primary)]">{{ $summary['pending_or_failed'] }}</div>
        </x-admin.card>
        <x-admin.card>
            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Reconciliation Required</div>
            <div class="mt-1 text-xl font-bold text-[var(--nb-text-primary)]">{{ $summary['reconciliation_count'] }}</div>
        </x-admin.card>
    </div>

    <x-admin.card>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-[2fr_1fr]">
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search Reference or Order</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="NB-PAY-..., NB-ORD-..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]" />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Status</label>
                <select wire:model.live="status" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Payment Records</option>
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($payments->isEmpty())
            <x-admin.empty-state icon="payments" title="No payments found" description="No payment records match the selected filters." />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="whitespace-nowrap px-4 py-3">Reference</th>
                            <th class="whitespace-nowrap px-4 py-3">Order & Customer</th>
                            <th class="whitespace-nowrap px-4 py-3">Method / Gateway</th>
                            <th class="whitespace-nowrap px-4 py-3">Expected</th>
                            <th class="whitespace-nowrap px-4 py-3">Captured</th>
                            <th class="whitespace-nowrap px-4 py-3">Status</th>
                            <th class="whitespace-nowrap px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($payments as $payment)
                            @php
                                $badgeVariant = match($payment->status->value) {
                                    'paid' => 'success',
                                    'failed' => 'danger',
                                    'reconciliation_required' => 'warning',
                                    default => 'info',
                                };
                            @endphp
                            <tr class="hover:bg-[var(--nb-surface-muted)]">
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">
                                    {{ $payment->payment_reference }}
                                    <div class="text-xs text-[var(--nb-text-secondary)]">{{ $payment->created_at?->format('d M Y H:i') }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($payment->order)
                                        <a href="{{ route('admin.orders.show', $payment->order) }}" class="font-medium text-[var(--nb-primary)] hover:underline">
                                            {{ $payment->order->order_code }}
                                        </a>
                                        <div class="text-xs text-[var(--nb-text-secondary)]">{{ $payment->order->customerProfile?->user?->name ?? 'Customer' }}</div>
                                    @endif
                                </td>
                                <td class="min-w-[160px] whitespace-nowrap px-4 py-3 text-[var(--nb-text-secondary)]">
                                    {{ $payment->payment_method->label() }} — {{ ucfirst($payment->gateway) }}@if($payment->is_sandbox) (Sandbox)@endif
                                </td>
                                <td class="px-4 py-3">₹{{ number_format($payment->expected_amount_paise / 100, 2) }}</td>
                                <td class="px-4 py-3 font-semibold text-[var(--nb-text-primary)]">₹{{ number_format($payment->captured_amount_paise / 100, 2) }}</td>
                                <td class="px-4 py-3"><x-admin.badge :variant="$badgeVariant">{{ $payment->status->label() }}</x-admin.badge></td>
                                <td class="min-w-[220px] px-4 py-3 align-top text-right">
                                    <div class="flex flex-wrap justify-end gap-1.5">
                                        <x-admin.button wire:click="inspectPayment({{ $payment->id }})" variant="secondary" size="sm">View Details</x-admin.button>
                                        @if ($payment->order)
                                            <x-admin.button href="{{ route('admin.orders.show', $payment->order) }}" variant="secondary" size="sm">View Order</x-admin.button>
                                        @endif
                                        @if ($payment->order && $payment->order->refunds->isNotEmpty() && auth()->user()?->can('refunds.view'))
                                            <x-admin.button href="{{ route('admin.refunds.index') }}" variant="secondary" size="sm">Refunds</x-admin.button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($payments->hasPages())
            <div class="border-t border-[var(--nb-border)] px-[18px] py-[14px]">{{ $payments->links() }}</div>
        @endif
        @endif
    </x-admin.card>

    @if ($inspectedPayment !== null)
        <x-admin.card title="Payment Details: {{ $inspectedPayment->payment_reference }}" subtitle="Gateway references and immutable transaction event history">
            <div class="mb-4 grid grid-cols-1 gap-3 text-xs sm:grid-cols-3">
                <div><span class="text-[var(--nb-text-secondary)]">Gateway Order ID:</span> <span class="break-all font-medium">{{ $inspectedPayment->gateway_order_id ?? 'N/A' }}</span></div>
                <div><span class="text-[var(--nb-text-secondary)]">Gateway Payment ID:</span> <span class="break-all font-medium">{{ $inspectedPayment->gateway_payment_id ?? 'N/A' }}</span></div>
                <div><span class="text-[var(--nb-text-secondary)]">Failure / Notes:</span> <span class="break-words font-medium">{{ $inspectedPayment->failure_reason ?? $inspectedPayment->reconciliation_notes ?? 'None' }}</span></div>
            </div>
            <div class="space-y-2 text-xs">
                @foreach ($inspectedPayment->events as $event)
                    <div class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-2.5">
                        <div class="font-medium text-[var(--nb-text-primary)]">{{ $event->event_type }} ({{ $event->from_status ?? 'none' }} → {{ $event->to_status }})</div>
                        <div class="text-[var(--nb-text-secondary)]">{{ $event->notes }} • {{ $event->created_at?->format('d M Y H:i') }}</div>
                    </div>
                @endforeach
            </div>
            <div class="mt-4">
                <x-admin.button wire:click="closeInspection" variant="secondary" size="sm">Close Details</x-admin.button>
            </div>
        </x-admin.card>
    @endif
</div>
