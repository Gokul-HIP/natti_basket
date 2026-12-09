<div class="space-y-6">
    <x-admin.page-header
        title="Payments"
        subtitle="Prepaid sandbox payment ledger, gateway references, and mismatch reconciliation."
    />

    <x-admin.card>
        <div class="max-w-xs">
            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Status</label>
            <select wire:model.live="status" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                <option value="">All Payment Records</option>
                @foreach ($statusOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($payments->isEmpty())
            <x-admin.empty-state icon="payments" title="No payments found" description="No payment records match the selected status." />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Reference</th>
                            <th class="px-4 py-3">Order</th>
                            <th class="px-4 py-3">Method / Gateway</th>
                            <th class="px-4 py-3">Expected</th>
                            <th class="px-4 py-3">Captured</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($payments as $payment)
                            <tr>
                                <td class="px-4 py-3 font-medium text-[var(--nb-text-primary)]">{{ $payment->payment_reference }}</td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('admin.orders.show', $payment->order) }}" class="text-[var(--nb-primary)] hover:underline">
                                        {{ $payment->order?->order_code }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-[var(--nb-text-secondary)]">
                                    {{ $payment->payment_method->label() }} ({{ $payment->gateway }}@if($payment->is_sandbox) sandbox @endif)
                                </td>
                                <td class="px-4 py-3">₹{{ number_format($payment->expected_amount_paise / 100, 2) }}</td>
                                <td class="px-4 py-3 font-semibold">₹{{ number_format($payment->captured_amount_paise / 100, 2) }}</td>
                                <td class="px-4 py-3">{{ $payment->status->label() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">{{ $payments->links() }}</div>
        @endif
    </x-admin.card>
</div>
