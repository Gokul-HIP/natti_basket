<div class="space-y-6">
    <x-admin.page-header
        title="Product Sales Report"
        subtitle="Paid non-sandbox order-line sales from immutable order snapshots. Incompatible package units are never combined; free gifts and cancelled orders are excluded."
    >
        <x-slot:actions>
            <x-admin.button :href="route('admin.reports.index', $queryParams)" variant="secondary" icon="arrow_back" wire:navigate>
                All Reports
            </x-admin.button>
        </x-slot:actions>
    </x-admin.page-header>

    @include('livewire.admin.reports.partials.period-filter', ['period' => $period, 'preset' => $preset, 'periodError' => $periodError])

    <div class="bg-card rounded-card border border-card-border shadow-card overflow-hidden">
        <div class="p-5 border-b border-card-border flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="font-headline-md text-primary font-bold">Product &amp; Line Sales Breakdown</h2>
                <p class="font-body-sm text-outline">
                    Grouped by product/package/basket snapshot identity. Category reflects the product's current category; historical category snapshots are not available.
                    @if ($canViewFinancial)
                        Amounts reflect historical line sales (not net revenue; excludes delivery charges and order-level refunds).
                    @endif
                </p>
            </div>
            <div class="w-full sm:w-72">
                <x-admin.input
                    type="search"
                    name="search"
                    placeholder="Search product or package..."
                    icon="search"
                    wire:model.live.debounce.300ms="search"
                />
            </div>
        </div>

        @if ($rows->isEmpty())
            <div class="p-8">
                <x-admin.empty-state
                    icon="eco"
                    title="No paid product sales in this period"
                    description="No paid non-sandbox order items match the selected date range and search filter."
                />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-surface-container-low/70 border-b border-card-border text-label-sm uppercase text-outline">
                            <th class="px-5 py-3 font-semibold">Product / Item (Snapshot)</th>
                            <th class="px-5 py-3 font-semibold">Current Category</th>
                            <th class="px-5 py-3 font-semibold">Package / Variant</th>
                            <th class="px-5 py-3 font-semibold text-right">Paid Qty</th>
                            <th class="px-5 py-3 font-semibold text-right">Orders</th>
                            @if ($canViewFinancial)
                                <th class="px-5 py-3 font-semibold text-right">Line Sales Amount</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-card-border/70 text-body-md">
                        @foreach ($rows as $row)
                            @php
                                $lineType = $row->line_type instanceof \App\Enums\OrderItemLineType ? $row->line_type->value : (string) $row->line_type;
                                $isBasket = $lineType === \App\Enums\OrderItemLineType::WeeklyBasket->value;
                                $qtyFormatted = rtrim(rtrim(number_format((float) $row->qty_sum, 3, '.', ''), '0'), '.');
                                $unit = trim((string) ($row->unit_label ?: ($isBasket ? 'baskets' : 'units')));
                            @endphp
                            <tr class="hover:bg-surface-container-low/40">
                                <td class="px-5 py-3 font-semibold text-primary">
                                    {{ $row->product_name ?: 'Item' }}
                                    @if ($isBasket)
                                        <x-admin.badge variant="info" class="ml-1.5 text-[11px]">Weekly Basket</x-admin.badge>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-on-surface-variant">{{ $row->category_name ?? 'Uncategorized' }}</td>
                                <td class="px-5 py-3 font-data-mono text-body-sm">{{ $row->package_label ?: '—' }}</td>
                                <td class="px-5 py-3 text-right font-data-mono">{{ $qtyFormatted }} {{ $unit }}</td>
                                <td class="px-5 py-3 text-right font-data-mono">{{ number_format((int) $row->order_count) }}</td>
                                @if ($canViewFinancial)
                                    <td class="px-5 py-3 text-right font-data-mono font-bold text-primary">{{ $money->formatPaise((int) $row->sales_paise) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($rows->hasPages())
                <div class="p-4 border-t border-card-border">
                    {{ $rows->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
