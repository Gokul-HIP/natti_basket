<div class="space-y-6">
    <x-admin.page-header
        title="Refund Summary"
        subtitle="Completed non-sandbox order refunds by processed_at event date, with orphan/duplicate-capture gateway refunds shown separately."
    >
        <x-slot:actions>
            <x-admin.button :href="route('admin.reports.index', $queryParams)" variant="secondary" icon="arrow_back" wire:navigate>
                All Reports
            </x-admin.button>
        </x-slot:actions>
    </x-admin.page-header>

    @include('livewire.admin.reports.partials.period-filter', ['period' => $period, 'preset' => $preset, 'periodError' => $periodError])

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
        <x-admin.stat-card
            label="Processed Order Refunds"
            :value="$money->formatPaise($summary['processed_refunds_paise'])"
            :caption="number_format($summary['processed_refunds_count']).' completed order refunds'"
            icon="currency_exchange"
        />
        <x-admin.stat-card
            label="Orphan Gateway Refunds"
            :value="$money->formatPaise($summary['orphan_gateway_refunds_paise'])"
            :caption="number_format($summary['orphan_gateway_refunds_count']).' duplicate-capture gateway refunds (separate)'"
            :badge="$summary['has_orphan_gateway_refunds'] ? 'Separate Ledger' : null"
            badgeVariant="warning"
            icon="warning"
        />
        <x-admin.stat-card
            label="Net Revenue Impact"
            :value="$money->formatPaise($summary['net_revenue_paise'])"
            caption="Captured payments minus processed order refunds only"
            icon="account_balance"
        />
    </div>

    <x-admin.alert variant="warning" title="Exclusions & Separate Gateway Tracking">
        Pending, processing, and failed refunds are excluded from completed refund totals. Sandbox refunds are excluded.
        Orphan/duplicate-capture Razorpay gateway refunds are listed separately below and are not subtracted from normal order revenue.
    </x-admin.alert>

    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        <div class="p-5 border-b border-card-border flex items-center justify-between gap-2">
            <div>
                <h2 class="font-headline-md text-primary font-bold">Processed Order Refunds</h2>
                <p class="font-body-sm text-outline">Non-sandbox <code>order_refunds</code> with status <code>processed</code>.</p>
            </div>
            <x-admin.badge variant="neutral" class="font-data-mono">{{ number_format($refunds->total()) }} records</x-admin.badge>
        </div>

        @if ($refunds->isEmpty())
            <div class="p-8">
                <x-admin.empty-state
                    icon="currency_exchange"
                    title="No processed order refunds"
                    description="No completed non-sandbox order refunds were recorded in this reporting period."
                />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-surface-container-low/70 border-b border-card-border text-label-sm uppercase text-outline">
                            <th class="px-5 py-3 font-semibold">Processed At (IST)</th>
                            <th class="px-5 py-3 font-semibold">Refund Reference</th>
                            <th class="px-5 py-3 font-semibold">Order</th>
                            <th class="px-5 py-3 font-semibold">Trigger</th>
                            <th class="px-5 py-3 font-semibold">Gateway</th>
                            <th class="px-5 py-3 font-semibold">Reason</th>
                            <th class="px-5 py-3 font-semibold text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-card-border/70 text-body-md">
                        @foreach ($refunds as $refund)
                            <tr class="hover:bg-surface-container-low/40">
                                <td class="px-5 py-3 font-data-mono text-body-sm">{{ $refund->processed_at?->timezone(\App\Support\ReportPeriod::TIMEZONE)->format('d M Y H:i') }}</td>
                                <td class="px-5 py-3 font-data-mono font-medium text-primary">{{ $refund->refund_reference }}</td>
                                <td class="px-5 py-3 font-data-mono">{{ $refund->order?->order_code ?? '—' }}</td>
                                <td class="px-5 py-3">{{ ucfirst(str_replace('_', ' ', (string) $refund->trigger_type)) }}</td>
                                <td class="px-5 py-3">{{ ucfirst((string) ($refund->gateway ?? '—')) }}</td>
                                <td class="px-5 py-3 text-on-surface-variant max-w-xs truncate" title="{{ $refund->reason }}">{{ $refund->reason ?: '—' }}</td>
                                <td class="px-5 py-3 text-right font-data-mono font-bold text-danger">{{ $money->formatPaise((int) $refund->amount_paise) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($refunds->hasPages())
                <div class="p-4 border-t border-card-border">
                    {{ $refunds->links() }}
                </div>
            @endif
        @endif
    </div>

    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        <div class="p-5 border-b border-card-border flex items-center justify-between gap-2">
            <div>
                <h2 class="font-headline-md text-primary font-bold">Separately Tracked Orphan / Duplicate-Capture Gateway Refunds</h2>
                <p class="font-body-sm text-outline">Non-winning Razorpay captures auto-refunded at the gateway (<code>razorpay_payments.is_winning_capture = 0</code>).</p>
            </div>
            <x-admin.badge variant="warning" class="font-data-mono">{{ number_format($orphanRefunds->total()) }} records</x-admin.badge>
        </div>

        @if ($orphanRefunds->isEmpty())
            <div class="p-6 text-body-sm text-outline">
                No orphan or duplicate-capture gateway refunds were recorded in this period.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-surface-container-low/70 border-b border-card-border text-label-sm uppercase text-outline">
                            <th class="px-5 py-3 font-semibold">Refunded At (IST)</th>
                            <th class="px-5 py-3 font-semibold">Razorpay Payment</th>
                            <th class="px-5 py-3 font-semibold">Gateway Refund ID</th>
                            <th class="px-5 py-3 font-semibold">Order</th>
                            <th class="px-5 py-3 font-semibold text-right">Refunded Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-card-border/70 text-body-md">
                        @foreach ($orphanRefunds as $orphan)
                            <tr class="hover:bg-surface-container-low/40">
                                <td class="px-5 py-3 font-data-mono text-body-sm">{{ $orphan->refunded_at?->timezone(\App\Support\ReportPeriod::TIMEZONE)->format('d M Y H:i') }}</td>
                                <td class="px-5 py-3 font-data-mono">{{ $orphan->razorpay_payment_id }}</td>
                                <td class="px-5 py-3 font-data-mono">{{ $orphan->refund_id ?? '—' }}</td>
                                <td class="px-5 py-3 font-data-mono">{{ $orphan->order?->order_code ?? '—' }}</td>
                                <td class="px-5 py-3 text-right font-data-mono font-bold text-primary">{{ $money->formatPaise((int) $orphan->refunded_amount_paise) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($orphanRefunds->hasPages())
                <div class="p-4 border-t border-card-border">
                    {{ $orphanRefunds->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
