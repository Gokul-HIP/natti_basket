<div class="space-y-6">
    <x-admin.page-header
        title="Payment Collections"
        subtitle="Captured non-sandbox order payments attributed by paid_at event timestamp. Failed, pending, and sandbox payments are excluded."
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
            label="Captured Payment Amount"
            :value="$money->formatPaise($summary['captured_paise'])"
            caption="Paid non-sandbox captures by paid_at"
            icon="payments"
        />
        <x-admin.stat-card
            label="Successful Captures"
            :value="number_format($summary['captured_count'])"
            caption="Paid non-sandbox payment records"
            icon="check_circle"
        />
        <x-admin.stat-card
            label="Distinct Paid Orders"
            :value="number_format($summary['distinct_paid_orders_count'])"
            caption="Multiple attempts for one order are counted once here"
            icon="receipt_long"
        />
    </div>

    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        <div class="p-5 border-b border-card-border flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="font-headline-md text-primary font-bold">Payment Method &amp; Gateway Breakdown</h2>
                <p class="font-body-sm text-outline">Grouped by persisted <code>payment_method</code> and <code>gateway</code>.</p>
            </div>
        </div>

        @if ($breakdown->isEmpty())
            <div class="p-6 text-body-sm text-outline">
                No captured non-sandbox payments found in {{ $period->label }}.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-surface-container-low/70 border-b border-card-border text-label-sm uppercase text-outline">
                            <th class="px-5 py-3 font-semibold">Payment Method</th>
                            <th class="px-5 py-3 font-semibold">Gateway</th>
                            <th class="px-5 py-3 font-semibold text-right">Successful Captures</th>
                            <th class="px-5 py-3 font-semibold text-right">Distinct Paid Orders</th>
                            <th class="px-5 py-3 font-semibold text-right">Captured Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-card-border/70 text-body-md">
                        @foreach ($breakdown as $row)
                            @php
                                $methodLabel = $row->payment_method instanceof \App\Enums\OrderPaymentMethod
                                    ? $row->payment_method->label()
                                    : (\App\Enums\OrderPaymentMethod::tryFrom((string) $row->payment_method)?->label() ?? ucfirst((string) ($row->payment_method ?? 'Unknown')));
                            @endphp
                            <tr class="hover:bg-surface-container-low/40">
                                <td class="px-5 py-3 font-semibold text-primary">{{ $methodLabel }}</td>
                                <td class="px-5 py-3">{{ ucfirst((string) ($row->gateway ?? '—')) }}</td>
                                <td class="px-5 py-3 text-right font-data-mono">{{ number_format((int) $row->payment_count) }}</td>
                                <td class="px-5 py-3 text-right font-data-mono">{{ number_format((int) $row->order_count) }}</td>
                                <td class="px-5 py-3 text-right font-data-mono font-bold text-primary">{{ $money->formatPaise((int) $row->captured_paise) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        <div class="p-5 border-b border-card-border flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="font-headline-md text-primary font-bold">Captured Payment Ledger</h2>
                <p class="font-body-sm text-outline">Paginated non-sandbox captured payments ordered by <code>paid_at</code>.</p>
            </div>
            <div class="w-full sm:w-56">
                <x-admin.select
                    name="methodFilter"
                    wire:model.live="methodFilter"
                    :options="$methodOptions"
                />
            </div>
        </div>

        @if ($collections->isEmpty())
            <div class="p-8">
                <x-admin.empty-state
                    icon="payments"
                    title="No captured payments"
                    description="No non-sandbox captured payments match the selected period and method filter."
                />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-surface-container-low/70 border-b border-card-border text-label-sm uppercase text-outline">
                            <th class="px-5 py-3 font-semibold">Paid At (IST)</th>
                            <th class="px-5 py-3 font-semibold">Payment Reference</th>
                            <th class="px-5 py-3 font-semibold">Order</th>
                            <th class="px-5 py-3 font-semibold">Channel</th>
                            <th class="px-5 py-3 font-semibold">Method</th>
                            <th class="px-5 py-3 font-semibold">Gateway</th>
                            <th class="px-5 py-3 font-semibold text-right">Captured Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-card-border/70 text-body-md">
                        @foreach ($collections as $payment)
                            <tr class="hover:bg-surface-container-low/40">
                                <td class="px-5 py-3 font-data-mono text-body-sm">{{ $payment->paid_at?->timezone(\App\Support\ReportPeriod::TIMEZONE)->format('d M Y H:i') }}</td>
                                <td class="px-5 py-3 font-data-mono font-medium text-primary">{{ $payment->payment_reference }}</td>
                                <td class="px-5 py-3 font-data-mono">{{ $payment->order?->order_code ?? '—' }}</td>
                                <td class="px-5 py-3">{{ ucfirst((string) ($payment->order?->source_channel ?? '—')) }}</td>
                                <td class="px-5 py-3">{{ $payment->payment_method?->label() ?? '—' }}</td>
                                <td class="px-5 py-3">{{ ucfirst((string) ($payment->gateway ?? '—')) }}</td>
                                <td class="px-5 py-3 text-right font-data-mono font-bold text-primary">{{ $money->formatPaise((int) $payment->captured_amount_paise) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($collections->hasPages())
                <div class="p-4 border-t border-card-border">
                    {{ $collections->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
