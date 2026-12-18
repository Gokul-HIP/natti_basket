<div class="space-y-6">
    <x-admin.page-header
        title="Revenue Summary"
        subtitle="Captured non-sandbox payments minus processed order refunds in Asia/Kolkata. Net revenue is cash-flow based, not accounting profit."
    >
        <x-slot:actions>
            <x-admin.button :href="route('admin.reports.index', $queryParams)" variant="secondary" icon="arrow_back" wire:navigate>
                All Reports
            </x-admin.button>
        </x-slot:actions>
    </x-admin.page-header>

    @include('livewire.admin.reports.partials.period-filter', ['period' => $period, 'preset' => $preset, 'periodError' => $periodError])

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
        <x-admin.stat-card
            label="Captured Payments"
            :value="$money->formatPaise($summary['captured_paise'])"
            :caption="number_format($summary['captured_count']).' paid captures across '.number_format($summary['distinct_paid_orders_count']).' orders'"
            icon="payments"
        />
        <x-admin.stat-card
            label="Processed Refunds"
            :value="$money->formatPaise($summary['processed_refunds_paise'])"
            :caption="number_format($summary['processed_refunds_count']).' processed order refunds'"
            icon="currency_exchange"
        />
        <x-admin.stat-card
            label="Net Revenue"
            :value="$money->formatPaise($summary['net_revenue_paise'])"
            caption="Captured payments − processed order refunds (unclamped)"
            :badge="$summary['net_revenue_paise'] < 0 ? 'Negative' : null"
            :badgeVariant="$summary['net_revenue_paise'] < 0 ? 'danger' : 'neutral'"
            icon="account_balance"
        />
        <x-admin.stat-card
            label="Orphan Gateway Refunds"
            :value="$money->formatPaise($summary['orphan_gateway_refunds_paise'])"
            :caption="number_format($summary['orphan_gateway_refunds_count']).' duplicate-capture gateway refunds (tracked separately)'"
            :badge="$summary['has_orphan_gateway_refunds'] ? 'Separate' : null"
            badgeVariant="warning"
            icon="info"
        />
    </div>

    <x-admin.alert variant="info" title="Accounting Definition & Separate Tracking">
        Net Revenue equals non-sandbox <strong>captured payments</strong> (by <code>paid_at</code>) minus non-sandbox <strong>processed order refunds</strong> (by <code>processed_at</code>).
        Orphan/duplicate-capture Razorpay gateway refunds are tracked separately and are <strong>never subtracted</strong> from normal order revenue. Net revenue does not represent accounting profit.
    </x-admin.alert>

    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        <div class="p-5 border-b border-card-border flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="font-headline-md text-primary font-bold">Daily Revenue Breakdown</h2>
                <p class="font-body-sm text-outline">Aggregated by Asia/Kolkata event date within {{ $period->label }}.</p>
            </div>
            <x-admin.badge variant="neutral" class="font-data-mono">{{ $daily->count() }} active {{ $daily->count() === 1 ? 'day' : 'days' }}</x-admin.badge>
        </div>

        @if ($daily->isEmpty())
            <div class="p-8">
                <x-admin.empty-state
                    icon="trending_up"
                    title="No financial events in this period"
                    description="No non-sandbox captured payments, processed refunds, or orphan gateway refunds occurred in the selected date range."
                />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-surface-container-low/70 border-b border-card-border text-label-sm uppercase text-outline">
                            <th class="px-5 py-3 font-semibold">Event Date (IST)</th>
                            <th class="px-5 py-3 font-semibold text-right">Captured Count</th>
                            <th class="px-5 py-3 font-semibold text-right">Captured Payments</th>
                            <th class="px-5 py-3 font-semibold text-right">Refund Count</th>
                            <th class="px-5 py-3 font-semibold text-right">Processed Refunds</th>
                            <th class="px-5 py-3 font-semibold text-right">Net Revenue</th>
                            <th class="px-5 py-3 font-semibold text-right">Orphan Gateway Refunds</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-card-border/70 text-body-md">
                        @foreach ($daily as $row)
                            <tr class="hover:bg-surface-container-low/40">
                                <td class="px-5 py-3 font-data-mono text-primary font-medium">{{ \Illuminate\Support\Carbon::parse($row['day'])->format('d M Y') }}</td>
                                <td class="px-5 py-3 text-right font-data-mono">{{ number_format($row['payment_count']) }}</td>
                                <td class="px-5 py-3 text-right font-data-mono text-primary">{{ $money->formatPaise($row['captured_paise']) }}</td>
                                <td class="px-5 py-3 text-right font-data-mono">{{ number_format($row['refund_count']) }}</td>
                                <td class="px-5 py-3 text-right font-data-mono text-danger">{{ $money->formatPaise($row['refunded_paise']) }}</td>
                                <td class="px-5 py-3 text-right font-data-mono font-bold {{ $row['net_paise'] < 0 ? 'text-danger' : 'text-primary' }}">
                                    {{ $money->formatPaise($row['net_paise']) }}
                                </td>
                                <td class="px-5 py-3 text-right font-data-mono text-outline">{{ $money->formatPaise($row['orphan_paise']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
