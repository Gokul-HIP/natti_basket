<div class="space-y-6">
    <x-admin.page-header
        title="Package Sales Report"
        subtitle="Package-specific sales from immutable order snapshots. Different package sizes and units are kept strictly separate."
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
                <h2 class="font-headline-md text-primary font-bold">Storefront Package Variants</h2>
                <p class="font-body-sm text-outline">Each product package ID and snapshot label is reported independently without unit conversion. Category reflects the product's current category; historical category snapshots are not available.</p>
            </div>
            <div class="w-full sm:w-72">
                <x-admin.input
                    type="search"
                    name="search"
                    placeholder="Search product or package size..."
                    icon="search"
                    wire:model.live.debounce.300ms="search"
                />
            </div>
        </div>

        @if ($rows->isEmpty())
            <div class="p-8">
                <x-admin.empty-state
                    icon="inventory_2"
                    title="No package sales in this period"
                    description="No paid non-sandbox storefront package items match the selected date range and search filter."
                />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-surface-container-low/70 border-b border-card-border text-label-sm uppercase text-outline">
                            <th class="px-5 py-3 font-semibold">Product (Snapshot)</th>
                            <th class="px-5 py-3 font-semibold">Current Category</th>
                            <th class="px-5 py-3 font-semibold">Package Size / Label</th>
                            <th class="px-5 py-3 font-semibold">Unit</th>
                            <th class="px-5 py-3 font-semibold text-right">Paid Qty</th>
                            <th class="px-5 py-3 font-semibold text-right">Orders</th>
                            @if ($canViewFinancial)
                                <th class="px-5 py-3 font-semibold text-right">Package Line Sales</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-card-border/70 text-body-md">
                        @foreach ($rows as $row)
                            @php
                                $qtyFormatted = rtrim(rtrim(number_format((float) $row->qty_sum, 3, '.', ''), '0'), '.');
                            @endphp
                            <tr class="hover:bg-surface-container-low/40">
                                <td class="px-5 py-3 font-semibold text-primary">{{ $row->product_name ?: 'Product' }}</td>
                                <td class="px-5 py-3 text-on-surface-variant">{{ $row->category_name ?? 'Uncategorized' }}</td>
                                <td class="px-5 py-3 font-data-mono font-medium">{{ $row->package_label ?: '—' }}</td>
                                <td class="px-5 py-3 font-data-mono text-outline">{{ $row->unit_label ?: '—' }}</td>
                                <td class="px-5 py-3 text-right font-data-mono">{{ $qtyFormatted }}</td>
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
