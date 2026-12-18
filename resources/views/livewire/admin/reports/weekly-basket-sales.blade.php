<div class="space-y-6">
    <x-admin.page-header
        title="Weekly Vegetable Basket Sales"
        subtitle="Each weekly basket is counted once using its own immutable order-item snapshot. Component snapshots are never expanded into additional product sales."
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
                <h2 class="font-headline-md text-primary font-bold">Weekly Basket Lines</h2>
                <p class="font-body-sm text-outline">Excludes unpaid, failed, sandbox, and cancelled orders.</p>
            </div>
            <div class="w-full sm:w-72">
                <x-admin.input
                    type="search"
                    name="search"
                    placeholder="Search weekly basket..."
                    icon="search"
                    wire:model.live.debounce.300ms="search"
                />
            </div>
        </div>

        @if ($rows->isEmpty())
            <div class="p-8">
                <x-admin.empty-state
                    icon="shopping_basket"
                    title="No weekly basket sales in this period"
                    description="No paid non-sandbox weekly basket orders match the selected date range and search filter."
                />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-surface-container-low/70 border-b border-card-border text-label-sm uppercase text-outline">
                            <th class="px-5 py-3 font-semibold">Weekly Basket (Snapshot)</th>
                            <th class="px-5 py-3 font-semibold">Label</th>
                            <th class="px-5 py-3 font-semibold text-right">Baskets Sold</th>
                            <th class="px-5 py-3 font-semibold text-right">Orders</th>
                            @if ($canViewFinancial)
                                <th class="px-5 py-3 font-semibold text-right">Basket Line Sales</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-card-border/70 text-body-md">
                        @foreach ($rows as $row)
                            @php
                                $qtyFormatted = rtrim(rtrim(number_format((float) $row->qty_sum, 3, '.', ''), '0'), '.');
                            @endphp
                            <tr class="hover:bg-surface-container-low/40">
                                <td class="px-5 py-3 font-semibold text-primary">{{ $row->product_name ?: 'Weekly Basket' }}</td>
                                <td class="px-5 py-3 font-data-mono text-body-sm">{{ $row->package_label ?: 'Weekly Basket' }}</td>
                                <td class="px-5 py-3 text-right font-data-mono">{{ $qtyFormatted }} {{ $row->unit_label ?: 'baskets' }}</td>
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
